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

namespace WSC\SyliusSuluIntegrationBundle\RecentOrders;

use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;

/**
 * Liest abgeschlossene Bestellungen: Kasse beendet, nicht storniert. Abgebrochene Warenkörbe
 * haben keinen Abschlusszeitpunkt und erscheinen deshalb nie.
 */
final class DoctrineRecentOrderSource implements RecentOrderSource
{
    /**
     * @param class-string<OrderInterface> $orderClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $orderClass,
    ) {
    }

    public function fetch(ChannelInterface $channel, int $limit, ?\DateTimeImmutable $since): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from($this->orderClass, 'o')
            ->where('o.channel = :channel')
            ->andWhere('o.checkoutCompletedAt IS NOT NULL')
            ->andWhere('o.state IN (:states)')
            ->setParameter('channel', $channel)
            ->setParameter('states', [OrderInterface::STATE_NEW, OrderInterface::STATE_FULFILLED])
            ->orderBy('o.checkoutCompletedAt', 'DESC')
            ->setMaxResults($limit);

        if (null !== $since) {
            $query->andWhere('o.checkoutCompletedAt >= :since')->setParameter('since', $since);
        }

        /** @var list<OrderInterface> $orders */
        $orders = $query->getQuery()->getResult();

        return $orders;
    }
}
