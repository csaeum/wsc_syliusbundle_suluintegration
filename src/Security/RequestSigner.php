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

namespace WSC\SyliusSuluIntegrationBundle\Security;

use Psr\Clock\ClockInterface;

/**
 * Signiert und prüft die serverseitigen Aufrufe der Sulu-Website.
 *
 * Signiert wird `Zeitstempel`, Methode, Pfad und der Hash des Bodys mit HMAC-SHA256.
 * Der Zeitstempel begrenzt, wie lange ein abgefangener Aufruf wiederholbar wäre.
 * Das gemeinsame Geheimnis kommt aus einer Umgebungsvariable und steht nie im Repository.
 */
final class RequestSigner
{
    private const MIN_SECRET_LENGTH = 32;

    public function __construct(
        private readonly string $secret,
        private readonly ClockInterface $clock,
        private readonly int $toleranceSeconds = 60,
    ) {
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'The shared secret must be at least %d characters long.',
                self::MIN_SECRET_LENGTH,
            ));
        }
    }

    public function sign(string $method, string $path, string $body, int $timestamp): string
    {
        return hash_hmac('sha256', $this->canonical($method, $path, $body, $timestamp), $this->secret);
    }

    public function isValid(string $method, string $path, string $body, string $timestamp, string $signature): bool
    {
        if (1 !== preg_match('/^\d{1,12}$/', $timestamp)) {
            return false;
        }

        $time = (int) $timestamp;

        if (abs($this->clock->now()->getTimestamp() - $time) > $this->toleranceSeconds) {
            return false;
        }

        return hash_equals($this->sign($method, $path, $body, $time), $signature);
    }

    private function canonical(string $method, string $path, string $body, int $timestamp): string
    {
        return implode("\n", [(string) $timestamp, strtoupper($method), $path, hash('sha256', $body)]);
    }
}
