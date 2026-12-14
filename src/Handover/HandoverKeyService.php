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

namespace WSC\SyliusSuluIntegrationBundle\Handover;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stellt Übergabe-Schlüssel aus und löst sie ein.
 *
 * Ein Schlüssel ist 256 Bit zufällig, wird nur als Hash gespeichert, ist an einen
 * Warenkorb und einen Channel gebunden, gilt kurz und lässt sich genau einmal einlösen.
 * Das Einlösen ist ein einziges bedingtes `UPDATE`: Zwei gleichzeitige Aufrufe mit
 * demselben Schlüssel können nie beide Erfolg haben.
 *
 * Der Klartext-Schlüssel taucht nirgends im Protokoll auf, auch nicht bei Fehlversuchen.
 */
final class HandoverKeyService
{
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly int $lifetimeSeconds = 300,
    ) {
        if ($lifetimeSeconds < 1) {
            throw new \InvalidArgumentException('The key lifetime must be at least one second.');
        }
    }

    /**
     * Stellt einen neuen Schlüssel aus und liefert ihn im Klartext (nur dieses eine Mal).
     */
    public function issue(string $cartToken, string $channelCode): string
    {
        if ('' === $cartToken || '' === $channelCode) {
            throw new \InvalidArgumentException('Cart token and channel code must not be empty.');
        }

        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = $this->utcNow();

        $this->connection->insert(HandoverKeyTable::NAME, [
            'key_hash' => $this->hash($key),
            'cart_token' => $cartToken,
            'channel_code' => $channelCode,
            'created_at' => $now->format(self::DATE_FORMAT),
            'expires_at' => $now->modify(sprintf('+%d seconds', $this->lifetimeSeconds))->format(self::DATE_FORMAT),
        ]);

        return $key;
    }

    /**
     * Löst einen Schlüssel ein.
     *
     * @throws HandoverException wenn der Schlüssel unbekannt, abgelaufen oder bereits benutzt ist
     */
    public function redeem(string $key): HandoverTicket
    {
        $hash = $this->hash($key);
        $now = $this->utcNow()->format(self::DATE_FORMAT);

        $claimed = $this->connection->executeStatement(
            'UPDATE ' . HandoverKeyTable::NAME . ' SET used_at = :now '
            . 'WHERE key_hash = :hash AND used_at IS NULL AND expires_at > :now',
            ['now' => $now, 'hash' => $hash],
        );

        if (1 !== $claimed) {
            throw $this->reject($hash);
        }

        /** @var array{cart_token: string, channel_code: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT cart_token, channel_code FROM ' . HandoverKeyTable::NAME . ' WHERE key_hash = :hash',
            ['hash' => $hash],
        );

        if (false === $row) {
            throw $this->reject($hash);
        }

        return new HandoverTicket($row['cart_token'], $row['channel_code']);
    }

    /**
     * Löscht benutzte und abgelaufene Schlüssel.
     *
     * @return int Anzahl der gelöschten Zeilen
     */
    public function purge(): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM ' . HandoverKeyTable::NAME . ' WHERE used_at IS NOT NULL OR expires_at <= :now',
            ['now' => $this->utcNow()->format(self::DATE_FORMAT)],
        );
    }

    private function reject(string $hash): HandoverException
    {
        /** @var array{used_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT used_at FROM ' . HandoverKeyTable::NAME . ' WHERE key_hash = :hash',
            ['hash' => $hash],
        );

        $failure = match (true) {
            false === $row => HandoverFailure::Unknown,
            null !== $row['used_at'] => HandoverFailure::Used,
            default => HandoverFailure::Expired,
        };

        // Only the reason is logged, never the key and never its hash.
        $this->logger->warning('Handover key rejected.', ['reason' => $failure->value]);

        return new HandoverException($failure);
    }

    private function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    private function utcNow(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
    }
}
