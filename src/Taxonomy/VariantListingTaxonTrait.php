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

namespace WSC\SyliusSuluIntegrationBundle\Taxonomy;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Das Kennzeichen "Variantenlisting" für die Taxon-Klasse des Shops.
 *
 * Wird in `App\Entity\Taxonomy\Taxon` mit `use` eingebunden (siehe README). Der Wert liegt
 * in genau einer Spalte (`variant_listing`), Voreinstellung aus: Bestehende Taxons
 * verhalten sich unverändert. Die Shop-API liefert ihn in der Taxon-Antwort mit aus,
 * damit Sulu ihn ohne Zusatzaufruf kennt.
 */
trait VariantListingTaxonTrait
{
    #[ORM\Column(name: 'variant_listing', type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['sylius:shop:taxon:index', 'sylius:shop:taxon:show', 'sylius:shop:taxon_tree:branch', 'sylius:shop:taxon_tree:path'])]
    protected bool $variantListing = false;

    public function isVariantListing(): bool
    {
        return $this->variantListing;
    }

    public function setVariantListing(bool $variantListing): void
    {
        $this->variantListing = $variantListing;
    }
}
