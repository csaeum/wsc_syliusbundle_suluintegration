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

use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Merkt sich in der Storefront-Sitzung, dass der Warenkorb aus Sulu kam und in welchem Channel.
 *
 * Nur wer über die Übergabe kommt, wird nach Abbruch oder Kauf nach Sulu zurückgeschickt. Ein
 * Kunde, der den Shop gewöhnlich benutzt, merkt von dem Bundle nichts.
 */
class HandoverMarker
{
    private const string KEY = 'wsc_sulu_integration.handover_channel';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function set(string $channelCode): void
    {
        $this->session()?->set(self::KEY, $channelCode);
    }

    public function get(): ?string
    {
        $value = $this->session()?->get(self::KEY);

        return \is_string($value) && '' !== $value ? $value : null;
    }

    public function clear(): void
    {
        $this->session()?->remove(self::KEY);
    }

    private function session(): ?\Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        try {
            return $this->requestStack->getSession();
        } catch (SessionNotFoundException) {
            return null;
        }
    }
}
