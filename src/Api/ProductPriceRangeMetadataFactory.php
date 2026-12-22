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

namespace WSC\SyliusSuluIntegrationBundle\Api;

use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use Sylius\Component\Core\Model\ProductInterface;
use WSC\SyliusSuluIntegrationBundle\Api\Filter\ProductPriceRangeFilter;

/**
 * Hängt den Preisfilter an die Produktliste der Shop-API.
 *
 * Sylius legt die Filter der Operation `sylius_api_shop_product_get_collection` in einer eigenen
 * Ressourcendatei fest. Statt diese Datei zu überschreiben (und bei jedem Sylius-Update nachzuführen),
 * ergänzt dieser Dekorator die Filterliste der Operation nach dem Aufbau der Metadaten. Dadurch
 * erscheint der Filter auch in `hydra:search` der Antwort.
 */
final class ProductPriceRangeMetadataFactory implements ResourceMetadataCollectionFactoryInterface
{
    public const string OPERATION = 'sylius_api_shop_product_get_collection';

    public function __construct(
        private readonly ResourceMetadataCollectionFactoryInterface $decorated,
    ) {
    }

    public function create(string $resourceClass): ResourceMetadataCollection
    {
        $collection = $this->decorated->create($resourceClass);

        if (!is_a($resourceClass, ProductInterface::class, true)) {
            return $collection;
        }

        foreach ($collection as $index => $resource) {
            $operations = $resource->getOperations();

            if (null === $operations || !$operations->has(self::OPERATION)) {
                continue;
            }

            $extended = new Operations();

            foreach ($operations as $name => $operation) {
                if (self::OPERATION === $name) {
                    $filters = $operation->getFilters() ?? [];

                    if (!\in_array(ProductPriceRangeFilter::SERVICE_ID, $filters, true)) {
                        $filters[] = ProductPriceRangeFilter::SERVICE_ID;
                    }

                    $operation = $operation->withFilters($filters);
                }

                $extended->add($name, $operation);
            }

            $collection[$index] = $resource->withOperations($extended);
        }

        return $collection;
    }
}
