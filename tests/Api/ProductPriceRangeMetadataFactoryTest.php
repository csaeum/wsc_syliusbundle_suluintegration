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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Api;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Product;
use WSC\SyliusSuluIntegrationBundle\Api\Filter\ProductPriceRangeFilter;
use WSC\SyliusSuluIntegrationBundle\Api\ProductPriceRangeMetadataFactory;

/**
 * Der Dekorator hängt den Filter genau an die Produktliste der Shop-API und sonst nirgends hin.
 * Das fängt auch ab, dass ein Sylius-Update die Operation umbenennt: Dann fehlt der Filter und der Test sagt es.
 */
#[CoversClass(ProductPriceRangeMetadataFactory::class)]
final class ProductPriceRangeMetadataFactoryTest extends TestCase
{
    public function testTheFilterIsAddedToTheShopProductList(): void
    {
        $result = $this->decorate(Product::class, [
            ProductPriceRangeMetadataFactory::OPERATION => ['existing.filter'],
            'sylius_api_admin_product_get_collection' => ['admin.filter'],
        ]);

        self::assertSame(['existing.filter', ProductPriceRangeFilter::SERVICE_ID], $this->filtersOf($result, ProductPriceRangeMetadataFactory::OPERATION));
        self::assertSame(['admin.filter'], $this->filtersOf($result, 'sylius_api_admin_product_get_collection'));
    }

    public function testAnOperationWithoutFiltersGetsOnlyOurs(): void
    {
        $result = $this->decorate(Product::class, [ProductPriceRangeMetadataFactory::OPERATION => null]);

        self::assertSame([ProductPriceRangeFilter::SERVICE_ID], $this->filtersOf($result, ProductPriceRangeMetadataFactory::OPERATION));
    }

    public function testAskingTwiceDoesNotAddTheFilterTwice(): void
    {
        $once = $this->decorate(Product::class, [ProductPriceRangeMetadataFactory::OPERATION => [ProductPriceRangeFilter::SERVICE_ID]]);

        self::assertSame([ProductPriceRangeFilter::SERVICE_ID], $this->filtersOf($once, ProductPriceRangeMetadataFactory::OPERATION));
    }

    public function testOtherResourcesStayUntouched(): void
    {
        $result = $this->decorate(\stdClass::class, [ProductPriceRangeMetadataFactory::OPERATION => ['existing.filter']]);

        self::assertSame(['existing.filter'], $this->filtersOf($result, ProductPriceRangeMetadataFactory::OPERATION));
    }

    /**
     * @param class-string                     $resourceClass
     * @param array<string, list<string>|null> $operations    operation name => filter ids
     */
    private function decorate(string $resourceClass, array $operations): ResourceMetadataCollection
    {
        $built = new Operations();

        foreach ($operations as $name => $filters) {
            $built->add($name, new GetCollection(name: $name, filters: $filters));
        }

        $collection = new ResourceMetadataCollection($resourceClass, [(new ApiResource(class: $resourceClass))->withOperations($built)]);

        $inner = new class ($collection) implements ResourceMetadataCollectionFactoryInterface {
            public function __construct(private readonly ResourceMetadataCollection $collection)
            {
            }

            public function create(string $resourceClass): ResourceMetadataCollection
            {
                return $this->collection;
            }
        };

        return (new ProductPriceRangeMetadataFactory($inner))->create($resourceClass);
    }

    /**
     * @return list<string>
     */
    private function filtersOf(ResourceMetadataCollection $collection, string $operation): array
    {
        $resource = $collection[0];
        self::assertNotNull($resource);

        $operations = $resource->getOperations();
        self::assertNotNull($operations);

        foreach ($operations as $name => $candidate) {
            if ($name === $operation) {
                return \array_values($candidate->getFilters() ?? []);
            }
        }

        self::fail(\sprintf('Operation "%s" is missing.', $operation));
    }
}
