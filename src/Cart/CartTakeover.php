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

namespace WSC\SyliusSuluIntegrationBundle\Cart;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Core\Storage\CartStorageInterface;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverException;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverFailure;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverTicket;

/**
 * Macht den über die Shop-API angelegten Warenkorb zum aktiven Warenkorb der Storefront-Sitzung.
 *
 * Die Storefront sucht ihren Warenkorb über die Sitzung (Order-ID je Channel), die Shop-API
 * adressiert ihn über den Token. Dieser Dienst schlägt die Brücke: Er findet die Bestellung
 * über den Token und trägt sie über `CartStorageInterface` in die Sitzung ein.
 *
 * Ein bereits vorhandener Storefront-Warenkorb wird dabei nicht gelöscht, sondern nur nicht
 * mehr als aktiver Warenkorb der Sitzung geführt. Gutschein, Mengen und Preise bleiben
 * erhalten, weil sie an der Bestellung hängen und nicht an der Sitzung.
 */
final class CartTakeover
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly CartStorageInterface $storage,
        private readonly ChannelContextInterface $channelContext,
    ) {
    }

    /**
     * @throws HandoverException wenn der Warenkorb fehlt oder zu einem anderen Channel gehört
     */
    public function takeOver(HandoverTicket $ticket): OrderInterface
    {
        $channel = $this->channelContext->getChannel();

        // The storefront session is keyed per channel; a cart for another channel would be invisible.
        if (!$channel instanceof ChannelInterface || $channel->getCode() !== $ticket->channelCode) {
            throw new HandoverException(HandoverFailure::ChannelMismatch);
        }

        $cart = $this->orders->findCartByTokenValueAndChannel($ticket->cartToken, $channel);

        if (!$cart instanceof OrderInterface || $cart->isEmpty()) {
            throw new HandoverException(HandoverFailure::CartUnavailable);
        }

        $this->storage->setForChannel($channel, $cart);

        return $cart;
    }
}
