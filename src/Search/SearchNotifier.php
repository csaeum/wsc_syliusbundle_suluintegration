<?php

/*
 * This file is part of WSC_SyliusBundle_SuluIntegration.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

declare(strict_types=1);

namespace WSC\SyliusSuluIntegrationBundle\Search;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Meldet geänderte Produkte an die Suche der Sulu-Website (#8).
 *
 * Gegenstelle: `POST /_wsc/search/products` im Sulu-Bundle `wsc_sulubundle_syliusheadless`. Der Rumpf
 * trägt nur Produktcodes, was ein Produkt heisst holt die Gegenstelle selbst aus der Shop-API. Die Signatur
 * ist HMAC-SHA256 über `<Zeit>.<Rumpf>`.
 *
 * Fehler werden protokolliert und nie geworfen: Die Administration darf nicht an der Suche hängen.
 * Geheimnis, Signatur und Adresse stehen nicht im Protokoll.
 */
final class SearchNotifier
{
    private const MIN_SECRET_LENGTH = 32;

    private const CHUNK_SIZE = 100;

    private bool $misconfigurationLogged = false;

    public function __construct(
        private readonly ChangedProducts $changes,
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
        private readonly ?string $url,
        private readonly ?string $secret,
        private readonly int $timeout = 10,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Ist die Meldung eingerichtet (Adresse oder Geheimnis gesetzt)? Ohne beides sammelt niemand etwas.
     * Eine halbe oder fehlerhafte Einrichtung zählt als eingerichtet und wird beim Senden gemeldet.
     */
    public function isConfigured(): bool
    {
        return (null !== $this->url && '' !== $this->url) || (null !== $this->secret && '' !== $this->secret);
    }

    /**
     * Sendet alles, was seit dem letzten Aufruf gesammelt wurde.
     */
    public function flush(): void
    {
        if ($this->changes->isEmpty()) {
            return;
        }

        $changes = $this->changes->drain();

        if (!$this->isConfigured()) {
            return;
        }

        if (!$this->isValid()) {
            $this->logMisconfigurationOnce();

            return;
        }

        foreach ($this->chunks($changes) as $chunk) {
            $this->send($chunk);
        }
    }

    /**
     * Die Signatur eines Rumpfes; öffentlich, damit ein Test sie gegen die Gegenstelle prüfen kann.
     */
    public function sign(string $body, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, (string) $this->secret);
    }

    private function isValid(): bool
    {
        return \is_string($this->url) && 1 === preg_match('#^https?://[^\s]+$#', $this->url)
            && \is_string($this->secret) && \strlen($this->secret) >= self::MIN_SECRET_LENGTH;
    }

    private function logMisconfigurationOnce(): void
    {
        if ($this->misconfigurationLogged) {
            return;
        }

        $this->misconfigurationLogged = true;
        $this->logger->warning('Suchmeldung nicht gesendet: search_webhook braucht eine absolute Adresse und ein Geheimnis von mindestens 32 Zeichen.');
    }

    /**
     * Teilt grosse Mengen (etwa nach einem Import) in Pakete zu höchstens {@see CHUNK_SIZE} Codes.
     *
     * @param array{updated: list<string>, removed: list<string>} $changes
     *
     * @return list<array{updated: list<string>, removed: list<string>}>
     */
    private function chunks(array $changes): array
    {
        $entries = [];

        foreach ($changes['updated'] as $code) {
            $entries[] = ['updated', $code];
        }

        foreach ($changes['removed'] as $code) {
            $entries[] = ['removed', $code];
        }

        $chunks = [];

        foreach (array_chunk($entries, self::CHUNK_SIZE) as $part) {
            $chunk = ['updated' => [], 'removed' => []];

            foreach ($part as [$kind, $code]) {
                $chunk[$kind][] = $code;
            }

            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param array{updated: list<string>, removed: list<string>} $payload
     */
    private function send(array $payload): void
    {
        $body = json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        // Ein zweiter Versuch genügt: Bei „502“ und Netzfehlern darf die Gegenstelle es erneut erhalten,
        // danach hilft der geplante Neuaufbau des Index.
        for ($attempt = 1; $attempt <= 2; ++$attempt) {
            $timestamp = $this->clock->now()->getTimestamp();

            try {
                $status = $this->httpClient->request('POST', (string) $this->url, [
                    'body' => $body,
                    'timeout' => $this->timeout,
                    'max_duration' => $this->timeout * 2,
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'X-WSC-Timestamp' => (string) $timestamp,
                        'X-WSC-Signature' => $this->sign($body, $timestamp),
                    ],
                ])->getStatusCode();
            } catch (ExceptionInterface $exception) {
                $this->logger->warning('Suchmeldung fehlgeschlagen (Versuch {versuch}): {grund}', [
                    'versuch' => $attempt,
                    'grund' => $exception::class,
                ]);

                continue;
            }

            if (200 === $status) {
                return;
            }

            if (502 !== $status) {
                // 401, 404 und 400 sind Einrichtungsfehler, ein zweiter Versuch ändert daran nichts.
                $this->logger->warning('Suchmeldung abgelehnt: Antwort {status}.', ['status' => $status]);

                return;
            }

            $this->logger->warning('Suchmeldung: Gegenstelle antwortet 502 (Versuch {versuch}).', ['versuch' => $attempt]);
        }
    }
}
