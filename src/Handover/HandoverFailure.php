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
 * Warum ein Übergabe-Schlüssel abgelehnt wurde.
 *
 * Dient nur der Protokollierung und den Tests. Dem Besucher wird in jedem Fall
 * dieselbe Meldung gezeigt, damit sich aus der Antwort nichts über vorhandene
 * Schlüssel ableiten lässt.
 */
enum HandoverFailure: string
{
    case Unknown = 'unknown';
    case Expired = 'expired';
    case Used = 'used';
    case CartUnavailable = 'cart_unavailable';
    case ChannelMismatch = 'channel_mismatch';
}
