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

namespace WSC\SyliusSuluIntegrationBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyTable;

/**
 * Legt die Tabelle für die Übergabe-Schlüssel an.
 */
final class Version20261114000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the table for Sulu cart handover keys';
    }

    public function up(Schema $schema): void
    {
        HandoverKeyTable::define($schema);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(HandoverKeyTable::NAME);
    }
}
