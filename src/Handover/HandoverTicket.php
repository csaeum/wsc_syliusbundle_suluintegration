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
 * Was ein eingelöster Schlüssel freigibt: genau einen Warenkorb in genau einem Channel.
 */
final readonly class HandoverTicket
{
    public function __construct(
        public string $cartToken,
        public string $channelCode,
    ) {
    }
}
