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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Taxonomy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use WSC\SyliusSuluIntegrationBundle\Taxonomy\VariantListingTaxonInterface;
use WSC\SyliusSuluIntegrationBundle\Taxonomy\VariantListingTaxonTrait;

/**
 * Ein Taxon ohne gesetzten Wert liefert die Voreinstellung "aus", keinen Fehler.
 */
#[CoversClass(VariantListingTaxonTrait::class)]
final class VariantListingTaxonTest extends TestCase
{
    public function testTheDefaultIsOff(): void
    {
        self::assertFalse($this->taxon()->isVariantListing());
    }

    public function testTheFlagCanBeSwitchedOnAndOffAgain(): void
    {
        $taxon = $this->taxon();

        $taxon->setVariantListing(true);
        self::assertTrue($taxon->isVariantListing());

        $taxon->setVariantListing(false);
        self::assertFalse($taxon->isVariantListing());
    }

    private function taxon(): VariantListingTaxonInterface
    {
        return new class () implements VariantListingTaxonInterface {
            use VariantListingTaxonTrait;
        };
    }
}
