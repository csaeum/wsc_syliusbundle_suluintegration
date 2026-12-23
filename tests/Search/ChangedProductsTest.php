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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Search;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use WSC\SyliusSuluIntegrationBundle\Search\ChangedProducts;

#[CoversClass(ChangedProducts::class)]
final class ChangedProductsTest extends TestCase
{
    public function testSeveralChangesToOneProductGiveOneEntry(): void
    {
        $changes = new ChangedProducts();
        $changes->markUpdated('Winter_Cap');
        $changes->markUpdated('Winter_Cap');
        $changes->markUpdated('Beach_Cap');

        self::assertSame(['updated' => ['Beach_Cap', 'Winter_Cap'], 'removed' => []], $changes->drain());
    }

    public function testARemovedProductIsNotListedAsUpdatedEvenIfChangedFirst(): void
    {
        $changes = new ChangedProducts();
        $changes->markUpdated('Old_Mug');
        $changes->markRemoved('Old_Mug');
        $changes->markUpdated('Old_Mug');

        self::assertSame(['updated' => [], 'removed' => ['Old_Mug']], $changes->drain());
    }

    public function testDrainingEmptiesTheCollector(): void
    {
        $changes = new ChangedProducts();
        $changes->markUpdated('A');

        self::assertFalse($changes->isEmpty());
        $changes->drain();
        self::assertTrue($changes->isEmpty());
        self::assertSame(['updated' => [], 'removed' => []], $changes->drain());
    }

    public function testEmptyCodesAreIgnored(): void
    {
        $changes = new ChangedProducts();
        $changes->markUpdated('');
        $changes->markRemoved('');

        self::assertTrue($changes->isEmpty());
    }
}
