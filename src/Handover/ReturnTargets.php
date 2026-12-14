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

/**
 * Wohin ein Kunde nach dem Checkout zurückkehrt — je Channel, ausschliesslich aus der Konfiguration.
 *
 * Eine Adresse kommt nie aus der Anfrage. Ohne eigene Angabe für einen Channel gelten die
 * allgemeinen Adressen; so reicht bei einem Webspace die Grundeinstellung, bei mehreren je
 * Channel ein Eintrag.
 */
final readonly class ReturnTargets
{
    /**
     * @param array<string, array{return_url?: ?string, thank_you_url?: ?string}> $channels
     */
    public function __construct(
        private string $returnUrl,
        private ?string $thankYouUrl,
        private array $channels = [],
    ) {
    }

    /**
     * Die Warenkorbseite in Sulu: Ziel bei Abbruch und bei einer fehlgeschlagenen Übergabe.
     */
    public function cartUrl(?string $channelCode = null): string
    {
        return $this->channel($channelCode)['return_url'] ?? $this->returnUrl;
    }

    /**
     * Die Dankesseite in Sulu; null, wenn keine eingerichtet ist (dann bleibt die Sylius-Seite).
     */
    public function thankYouUrl(?string $channelCode = null): ?string
    {
        return $this->channel($channelCode)['thank_you_url'] ?? $this->thankYouUrl;
    }

    /**
     * Hängt einen Parameter an eine Adresse, die schon eine Abfrage haben kann.
     */
    public static function withQuery(string $url, string $name, string $value): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . rawurlencode($name) . '=' . rawurlencode($value);
    }

    /**
     * @return array{return_url?: ?string, thank_you_url?: ?string}
     */
    private function channel(?string $channelCode): array
    {
        return null !== $channelCode ? ($this->channels[$channelCode] ?? []) : [];
    }
}
