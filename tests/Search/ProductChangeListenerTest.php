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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTaxonInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Product\Model\ProductTranslationInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use WSC\SyliusSuluIntegrationBundle\Search\ChangedProducts;
use WSC\SyliusSuluIntegrationBundle\Search\ProductChangeListener;
use WSC\SyliusSuluIntegrationBundle\Search\SearchNotifier;

#[CoversClass(ProductChangeListener::class)]
final class ProductChangeListenerTest extends TestCase
{
    public function testProductsAndTheirPartsAreCollected(): void
    {
        $changes = new ChangedProducts();
        $created = $this->product('New_Cap');
        $renamed = $this->product('Renamed_Cap');
        $variantOwner = $this->product('Variant_Cap');
        $taxonOwner = $this->product('Taxon_Cap');

        $translation = $this->createStub(ProductTranslationInterface::class);
        $translation->method('getTranslatable')->willReturn($renamed);
        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getProduct')->willReturn($variantOwner);
        $productTaxon = $this->createStub(ProductTaxonInterface::class);
        $productTaxon->method('getProduct')->willReturn($taxonOwner);

        $this->listener($changes, true)->onFlush($this->args([$created], [$translation, $variant, $productTaxon], []));

        self::assertSame(
            ['updated' => ['New_Cap', 'Renamed_Cap', 'Taxon_Cap', 'Variant_Cap'], 'removed' => []],
            $changes->drain(),
        );
    }

    public function testADeletedProductIsRemovedAndADeletedPartUpdatesItsProduct(): void
    {
        $changes = new ChangedProducts();
        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getProduct')->willReturn($this->product('Kept_Cap'));

        $this->listener($changes, true)->onFlush($this->args([], [], [$this->product('Old_Mug'), $variant]));

        self::assertSame(['updated' => ['Kept_Cap'], 'removed' => ['Old_Mug']], $changes->drain());
    }

    public function testNothingIsCollectedWhenTheSenderIsNotConfigured(): void
    {
        $changes = new ChangedProducts();

        $this->listener($changes, false)->onFlush($this->args([$this->product('A')], [], []));

        self::assertTrue($changes->isEmpty());
    }

    public function testUnrelatedEntitiesAreIgnored(): void
    {
        $changes = new ChangedProducts();

        $this->listener($changes, true)->onFlush($this->args([new \stdClass()], [new \stdClass()], [new \stdClass()]));

        self::assertTrue($changes->isEmpty());
    }

    private function product(string $code): ProductInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getCode')->willReturn($code);

        return $product;
    }

    private function listener(ChangedProducts $changes, bool $configured): ProductChangeListener
    {
        $notifier = new SearchNotifier(
            $changes,
            new MockHttpClient(),
            new MockClock(),
            $configured ? 'https://sulu.example.test/_wsc/search/products' : null,
            $configured ? str_repeat('s', 40) : null,
        );

        return new ProductChangeListener($changes, $notifier);
    }

    /**
     * @param list<object> $insertions
     * @param list<object> $updates
     * @param list<object> $deletions
     */
    private function args(array $insertions, array $updates, array $deletions): OnFlushEventArgs
    {
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn($insertions);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updates);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deletions);

        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($manager);
    }
}
