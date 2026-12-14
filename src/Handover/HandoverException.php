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
 * Ein Übergabe-Schlüssel konnte nicht eingelöst werden.
 */
final class HandoverException extends \RuntimeException
{
    public function __construct(public readonly HandoverFailure $failure)
    {
        parent::__construct('Handover key rejected: ' . $failure->value);
    }
}
