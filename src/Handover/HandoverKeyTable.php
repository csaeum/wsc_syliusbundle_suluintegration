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

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * Tabellendefinition der Übergabe-Schlüssel.
 *
 * Eine Stelle für das Schema: Die Migration und die Tests bauen die Tabelle daraus,
 * damit beide nie auseinanderlaufen.
 */
final class HandoverKeyTable
{
    public const NAME = 'wsc_sulu_handover_key';

    public static function define(Schema $schema): Table
    {
        $table = $schema->createTable(self::NAME);
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('key_hash', Types::STRING, ['length' => 64, 'fixed' => true]);
        $table->addColumn('cart_token', Types::STRING, ['length' => 255]);
        $table->addColumn('channel_code', Types::STRING, ['length' => 255]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['key_hash'], 'uniq_wsc_handover_key_hash');
        $table->addIndex(['expires_at'], 'idx_wsc_handover_expires');

        return $table;
    }
}
