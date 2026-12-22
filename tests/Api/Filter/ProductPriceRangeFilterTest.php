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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Api\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\RuntimeException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\ApiBundle\Serializer\ContextKeys;
use Sylius\Component\Core\Model\Product;
use WSC\SyliusSuluIntegrationBundle\Api\Filter\ProductPriceRangeFilter;

/**
 * Beschreibung für `hydra:search` und die Fehlerwege des Filters. Die Abfrage selbst
 * (Unterabfrage über die erste aktivierte Variante) wird am laufenden Shop geprüft,
 * siehe docs/architecture.md.
 */
#[CoversClass(ProductPriceRangeFilter::class)]
final class ProductPriceRangeFilterTest extends TestCase
{
    public function testTheServiceIdIsTheClassName(): void
    {
        self::assertSame(ProductPriceRangeFilter::class, ProductPriceRangeFilter::SERVICE_ID);
    }

    public function testTheDescriptionNamesBothBounds(): void
    {
        $description = (new ProductPriceRangeFilter())->getDescription(Product::class);

        self::assertSame(['price[gte]', 'price[lte]'], \array_keys($description));

        foreach ($description as $entry) {
            self::assertSame('price', $entry['property']);
            self::assertFalse($entry['required']);
            self::assertSame('integer', $entry['schema']['type']);
        }
    }

    public function testOtherParametersAreLeftAlone(): void
    {
        $builder = $this->createMock(QueryBuilder::class);
        $builder->expects(self::never())->method('andWhere');

        (new ProductPriceRangeFilter())->apply($builder, new QueryNameGenerator(), 'Product', null, ['filters' => ['order' => ['price' => 'asc'], 'taxon' => 'x']]);
    }

    public function testAnInvalidValueFailsBeforeTheQueryIsTouched(): void
    {
        $builder = $this->createMock(QueryBuilder::class);
        $builder->expects(self::never())->method('andWhere');

        $this->expectException(InvalidArgumentException::class);

        (new ProductPriceRangeFilter())->apply($builder, new QueryNameGenerator(), 'Product', null, ['filters' => ['price' => ['gte' => '-5']]]);
    }

    public function testWithoutAChannelInTheContextItRefusesToGuess(): void
    {
        $builder = $this->createMock(QueryBuilder::class);
        $builder->method('getEntityManager')->willReturn($this->createMock(EntityManagerInterface::class));
        $builder->expects(self::never())->method('andWhere');

        $this->expectException(RuntimeException::class);

        (new ProductPriceRangeFilter())->apply($builder, new QueryNameGenerator(), 'Product', null, [
            'filters' => ['price' => ['gte' => '100']],
            ContextKeys::CHANNEL => null,
        ]);
    }
}
