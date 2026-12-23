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

namespace WSC\SyliusSuluIntegrationBundle\Search;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Sylius\Component\Core\Model\ImageInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTaxonInterface;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;
use Sylius\Component\Product\Model\ProductVariantInterface;
use Sylius\Resource\Model\TranslationInterface;

/**
 * Merkt sich beim Speichern, welche Produkte sich geändert haben (#8).
 *
 * Läuft in `onFlush`, weil nur dort die gelöschten Objekte noch greifbar sind. Gesendet wird
 * später, nach der Antwort (siehe {@see SearchNotifierSubscriber}), nie mitten im Speichern.
 */
final class ProductChangeListener
{
    public function __construct(
        private readonly ChangedProducts $changes,
        private readonly SearchNotifier $notifier,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (!$this->notifier->isConfigured()) {
            return;
        }

        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity) {
            $this->collect($entity, false);
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->collect($entity, true);
        }
    }

    private function collect(object $entity, bool $deleted): void
    {
        if ($entity instanceof ProductInterface) {
            $this->mark($entity->getCode(), $deleted);

            return;
        }

        // Teile eines Produkts: Das Produkt ist dann geändert, auch wenn nur der Teil gelöscht wird.
        $product = match (true) {
            $entity instanceof ProductVariantInterface,
            $entity instanceof ProductTaxonInterface,
            $entity instanceof ProductAttributeValueInterface => $entity->getProduct(),
            $entity instanceof ImageInterface => $entity->getOwner(),
            $entity instanceof TranslationInterface => $entity->getTranslatable(),
            default => null,
        };

        if ($product instanceof ProductInterface) {
            $this->mark($product->getCode(), false);
        }
    }

    private function mark(?string $code, bool $deleted): void
    {
        if (null === $code) {
            return;
        }

        $deleted ? $this->changes->markRemoved($code) : $this->changes->markUpdated($code);
    }
}
