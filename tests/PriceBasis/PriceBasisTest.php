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

namespace WSC\SyliusSuluIntegrationBundle\Tests\PriceBasis;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Addressing\Model\ZoneInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Sylius\Component\Taxation\Model\TaxCategoryInterface;
use Sylius\Component\Taxation\Model\TaxRateInterface;
use Sylius\Component\Taxation\Resolver\TaxRateResolverInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use WSC\SyliusSuluIntegrationBundle\Controller\PriceBasisController;
use WSC\SyliusSuluIntegrationBundle\PriceBasis\PriceBasisProvider;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

#[CoversClass(PriceBasisProvider::class)]
#[CoversClass(PriceBasisController::class)]
final class PriceBasisTest extends TestCase
{
    private const SECRET = 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';
    private const PATH = '/wsc/sulu/price-basis/FASHION_WEB/CAP_1';

    private MockClock $clock;
    private RequestSigner $signer;
    private bool $channelExists = true;
    private bool $productExists = true;
    private bool $hasZone = true;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-06 12:00:00 UTC');
        $this->signer = new RequestSigner(self::SECRET, $this->clock, 60);
        $this->channelExists = true;
        $this->productExists = true;
        $this->hasZone = true;
    }

    public function testTheBasisIsReportedPerVariantWithoutAnyAmount(): void
    {
        $response = ($this->controller())($this->signed(), 'FASHION_WEB', 'CAP_1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'variants' => [
                'CAP_1-s' => ['taxCategory' => 'other', 'rate' => 0.2, 'includedInPrice' => false],
                'CAP_1-t' => ['taxCategory' => 'clothing', 'rate' => 0.07, 'includedInPrice' => true],
            ],
        ], json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function testWithoutAZoneNothingIsClaimedAboutTheRate(): void
    {
        $this->hasZone = false;

        $response = ($this->controller())($this->signed(), 'FASHION_WEB', 'CAP_1');
        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($data);
        self::assertSame(['taxCategory' => 'other', 'rate' => null, 'includedInPrice' => null], $data['variants']['CAP_1-s']);
    }

    public function testAnInvalidSignatureRevealsNothing(): void
    {
        $request = Request::create(self::PATH, 'GET', [], [], [], [
            'HTTP_X_WSC_TIMESTAMP' => (string) $this->clock->now()->getTimestamp(),
            'HTTP_X_WSC_SIGNATURE' => 'wrong',
        ]);

        $response = ($this->controller())($request, 'FASHION_WEB', 'CAP_1');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('{"error":"unauthorized"}', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testAnUnknownChannelOrProductIsNotFound(): void
    {
        $this->channelExists = false;
        self::assertSame(404, ($this->controller())($this->signed(), 'FASHION_WEB', 'CAP_1')->getStatusCode());

        $this->channelExists = true;
        $this->productExists = false;
        self::assertSame(404, ($this->controller())($this->signed(), 'FASHION_WEB', 'CAP_1')->getStatusCode());
    }

    private function signed(): Request
    {
        $timestamp = $this->clock->now()->getTimestamp();

        return Request::create(self::PATH, 'GET', [], [], [], [
            'HTTP_X_WSC_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WSC_SIGNATURE' => $this->signer->sign('GET', self::PATH, '', $timestamp),
        ]);
    }

    private function controller(): PriceBasisController
    {
        $zone = $this->createStub(ZoneInterface::class);
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getDefaultTaxZone')->willReturn($this->hasZone ? $zone : null);

        $channels = $this->createStub(ChannelRepositoryInterface::class);
        $channels->method('findOneByCode')->willReturn($this->channelExists ? $channel : null);

        $product = $this->createStub(ProductInterface::class);
        $product->method('getVariants')->willReturn(new ArrayCollection([
            $this->variant('CAP_1-s', 'other'),
            $this->variant('CAP_1-t', 'clothing'),
        ]));

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('findOneByChannelAndCode')->willReturn($this->productExists ? $product : null);

        $resolver = $this->createStub(TaxRateResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            fn (ProductVariantInterface $variant): TaxRateInterface => $this->rate('other' === $variant->getTaxCategory()?->getCode()),
        );

        return new PriceBasisController(
            $this->signer,
            new PriceBasisProvider($resolver),
            $channels,
            $products,
            new NullLogger(),
            300,
        );
    }

    private function variant(string $code, string $category): ProductVariantInterface
    {
        $taxCategory = $this->createStub(TaxCategoryInterface::class);
        $taxCategory->method('getCode')->willReturn($category);

        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getCode')->willReturn($code);
        $variant->method('getTaxCategory')->willReturn($taxCategory);

        return $variant;
    }

    private function rate(bool $added): TaxRateInterface
    {
        $rate = $this->createStub(TaxRateInterface::class);
        $rate->method('getAmount')->willReturn($added ? 0.2 : 0.07);
        $rate->method('isIncludedInPrice')->willReturn(!$added);

        return $rate;
    }
}
