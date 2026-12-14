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
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fügt dem Taxon das Kennzeichen "Variantenlisting" hinzu, bestehende Taxons bleiben aus.
 */
final class Version20261115000001 extends AbstractMigration
{
    private const string TABLE = 'sylius_taxon';

    public function getDescription(): string
    {
        return 'Add the variant listing flag to taxons (default off)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        if (!$table->hasColumn('variant_listing')) {
            $table->addColumn('variant_listing', Types::BOOLEAN, ['default' => false, 'notnull' => true]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        if ($table->hasColumn('variant_listing')) {
            $table->dropColumn('variant_listing');
        }
    }
}
