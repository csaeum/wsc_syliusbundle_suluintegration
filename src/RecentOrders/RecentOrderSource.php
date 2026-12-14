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

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;

/**
 * Liefert die zuletzt abgeschlossenen Bestellungen eines Channels, neueste zuerst.
 */
interface RecentOrderSource
{
    /**
     * @return list<OrderInterface>
     */
    public function fetch(ChannelInterface $channel, int $limit, ?\DateTimeImmutable $since): array;
}
