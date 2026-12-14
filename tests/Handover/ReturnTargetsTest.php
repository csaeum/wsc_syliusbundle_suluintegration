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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Handover;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use WSC\SyliusSuluIntegrationBundle\Handover\ReturnTargets;

#[CoversClass(ReturnTargets::class)]
final class ReturnTargetsTest extends TestCase
{
    public function testTheDefaultsApplyWithoutAChannelEntry(): void
    {
        $targets = new ReturnTargets('https://a.test/cart', 'https://a.test/thanks');

        self::assertSame('https://a.test/cart', $targets->cartUrl('ANY'));
        self::assertSame('https://a.test/thanks', $targets->thankYouUrl('ANY'));
        self::assertSame('https://a.test/cart', $targets->cartUrl());
    }

    public function testEachChannelFindsItsOwnWebspace(): void
    {
        $targets = new ReturnTargets('https://a.test/cart', 'https://a.test/thanks', [
            'SHOP_B' => ['return_url' => 'https://b.test/cart', 'thank_you_url' => 'https://b.test/thanks'],
        ]);

        self::assertSame('https://b.test/cart', $targets->cartUrl('SHOP_B'));
        self::assertSame('https://b.test/thanks', $targets->thankYouUrl('SHOP_B'));
        self::assertSame('https://a.test/cart', $targets->cartUrl('SHOP_A'));
        self::assertSame('https://a.test/thanks', $targets->thankYouUrl('SHOP_A'));
    }

    public function testAChannelMayOverrideOnlyOneTarget(): void
    {
        $targets = new ReturnTargets('https://a.test/cart', 'https://a.test/thanks', [
            'SHOP_B' => ['return_url' => 'https://b.test/cart', 'thank_you_url' => null],
        ]);

        self::assertSame('https://b.test/cart', $targets->cartUrl('SHOP_B'));
        self::assertSame('https://a.test/thanks', $targets->thankYouUrl('SHOP_B'));
    }

    public function testWithoutAThankYouUrlThereIsNone(): void
    {
        self::assertNull((new ReturnTargets('https://a.test/cart', null))->thankYouUrl('X'));
    }

    public function testQueryParametersAreAppendedCorrectly(): void
    {
        self::assertSame('https://a.test/t?wsc_order=000000012', ReturnTargets::withQuery('https://a.test/t', 'wsc_order', '000000012'));
        self::assertSame('https://a.test/t?x=1&wsc_order=A%2FB', ReturnTargets::withQuery('https://a.test/t?x=1', 'wsc_order', 'A/B'));
    }
}
