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

namespace WSC\SyliusSuluIntegrationBundle\Api\Filter;

use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use Sylius\Bundle\ApiBundle\Serializer\ContextKeys;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ChannelPricingInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;

/**
 * Preisbereich für die Produktliste der Shop-API: `price[gte]=2000&price[lte]=5000`.
 *
 * Bezugsgröße ist der Preis der Variante, die auch `order[price]` und die Anzeige verwenden: die
 * erste aktivierte Variante (kleinste `position`) im Channel der Anfrage. Sonst widersprächen sich
 * Filter, Sortierung und der Preis auf der Kachel. Der Preis ist `channel_pricing.price` und enthält
 * damit bereits Katalog-Aktionen; Steuern werden nicht umgerechnet (siehe Preisbasis-Endpunkt, #27).
 *
 * Die Bedingung steht in einer Unterabfrage (`EXISTS`), nicht in Joins der Hauptabfrage. Damit
 * kollidiert sie weder mit den Aliassen von `ProductPriceOrderFilter` noch erzeugt sie doppelte
 * Zeilen, und Trefferzahl und Seitenzahl bleiben richtig.
 */
final class ProductPriceRangeFilter extends AbstractFilter
{
    /** Die Kennung des Dienstes ist sein Klassenname; unter ihr findet API Platform den Filter. */
    public const string SERVICE_ID = self::class;

    private const string PROPERTY = 'price';

    protected function filterProperty(
        string $property,
        mixed $value,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if (self::PROPERTY !== $property) {
            return;
        }

        $range = PriceRange::fromQuery($value);

        $channel = $context[ContextKeys::CHANNEL] ?? null;

        if (!$channel instanceof ChannelInterface) {
            throw new RuntimeException('The "price" filter needs the channel of the request in the context.');
        }

        $entityManager = $queryBuilder->getEntityManager();
        $root = $queryBuilder->getRootAliases()[0];

        $variant = $queryNameGenerator->generateJoinAlias('wscVariant');
        $pricing = $queryNameGenerator->generateJoinAlias('wscPricing');
        $first = $queryNameGenerator->generateJoinAlias('wscFirst');

        // Position der ersten aktivierten Variante dieses Produkts, wie in ProductPriceOrderFilter.
        $firstPosition = $entityManager->createQueryBuilder()
            ->select(\sprintf('MIN(%s.position)', $first))
            ->from(ProductVariantInterface::class, $first)
            ->andWhere(\sprintf('%s.product = %s', $first, $root))
            ->andWhere(\sprintf('%s.enabled = true', $first));

        $channelParameter = $queryNameGenerator->generateParameterName('wscChannel');

        // Preiszeilen des Channels im gewünschten Bereich; ohne Join, damit der Paginator der
        // Hauptabfrage keine Alias-Kollision erzeugt.
        $pricesInRange = $entityManager->createQueryBuilder()
            ->select($pricing . '.id')
            ->from(ChannelPricingInterface::class, $pricing)
            ->andWhere(\sprintf('%s.productVariant = %s', $pricing, $variant))
            ->andWhere(\sprintf('%s.channelCode = :%s', $pricing, $channelParameter));

        $queryBuilder->setParameter($channelParameter, $channel->getCode());

        if (null !== $range->min) {
            $parameter = $queryNameGenerator->generateParameterName('wscPriceMin');
            $pricesInRange->andWhere(\sprintf('%s.price >= :%s', $pricing, $parameter));
            $queryBuilder->setParameter($parameter, $range->min);
        }

        if (null !== $range->max) {
            $parameter = $queryNameGenerator->generateParameterName('wscPriceMax');
            $pricesInRange->andWhere(\sprintf('%s.price <= :%s', $pricing, $parameter));
            $queryBuilder->setParameter($parameter, $range->max);
        }

        $exists = $entityManager->createQueryBuilder()
            ->select($variant . '.id')
            ->from(ProductVariantInterface::class, $variant)
            ->andWhere(\sprintf('%s.product = %s', $variant, $root))
            ->andWhere(\sprintf('%s.enabled = true', $variant))
            ->andWhere(\sprintf('%s.position = (%s)', $variant, $firstPosition->getDQL()))
            ->andWhere(\sprintf('EXISTS (%s)', $pricesInRange->getDQL()));

        $queryBuilder->andWhere(\sprintf('EXISTS (%s)', $exists->getDQL()));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getDescription(string $resourceClass): array
    {
        $description = [];

        foreach ([PriceRange::LOWER, PriceRange::UPPER] as $operator) {
            $description[\sprintf('%s[%s]', self::PROPERTY, $operator)] = [
                'property' => self::PROPERTY,
                'type' => 'int',
                'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 0],
            ];
        }

        return $description;
    }
}
