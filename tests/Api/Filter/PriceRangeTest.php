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

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SyliusSuluIntegrationBundle\Api\Filter\PriceRange;

/**
 * Der Preisbereich aus der Abfrage: gültige Werte, Grenzfälle und Fehler, die als 400 enden.
 */
#[CoversClass(PriceRange::class)]
final class PriceRangeTest extends TestCase
{
    public function testBothBoundsAreRead(): void
    {
        $range = PriceRange::fromQuery(['gte' => '2000', 'lte' => '5000']);

        self::assertSame(2000, $range->min);
        self::assertSame(5000, $range->max);
    }

    public function testOnlyTheLowerBound(): void
    {
        $range = PriceRange::fromQuery(['gte' => '2000']);

        self::assertSame(2000, $range->min);
        self::assertNull($range->max);
    }

    public function testOnlyTheUpperBound(): void
    {
        $range = PriceRange::fromQuery(['lte' => '5000']);

        self::assertNull($range->min);
        self::assertSame(5000, $range->max);
    }

    public function testZeroAndEqualBoundsAreValid(): void
    {
        $range = PriceRange::fromQuery(['gte' => '0', 'lte' => '0']);

        self::assertSame(0, $range->min);
        self::assertSame(0, $range->max);
    }

    public function testIntegersAreAccepted(): void
    {
        self::assertSame(7, PriceRange::fromQuery(['gte' => 7])->min);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield 'no array' => ['5000'];
        yield 'empty array' => [[]];
        yield 'unknown operator' => [['gt' => '5']];
        yield 'numeric key' => [['5000']];
        yield 'negative' => [['gte' => '-1']];
        yield 'text' => [['gte' => 'abc']];
        yield 'decimal' => [['lte' => '10.5']];
        yield 'empty string' => [['gte' => '']];
        yield 'too long' => [['lte' => '1234567890123']];
        yield 'nested array' => [['gte' => ['1']]];
        yield 'float' => [['gte' => 1.5]];
        yield 'lower above upper' => [['gte' => '9000', 'lte' => '1000']];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreRefusedWithAClearError(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        PriceRange::fromQuery($value);
    }
}
