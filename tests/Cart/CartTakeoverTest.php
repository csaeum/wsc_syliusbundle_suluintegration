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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Cart;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Core\Storage\CartStorageInterface;
use WSC\SyliusSuluIntegrationBundle\Cart\CartTakeover;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverException;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverFailure;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverTicket;

#[CoversClass(CartTakeover::class)]
final class CartTakeoverTest extends TestCase
{
    public function testTheCartBecomesTheActiveCartOfTheSession(): void
    {
        $channel = $this->channel('FASHION_WEB');
        $cart = $this->cart(false);

        $orders = $this->createMock(OrderRepositoryInterface::class);
        $orders->expects(self::once())->method('findCartByTokenValueAndChannel')->with('tok', $channel)->willReturn($cart);

        $storage = $this->createMock(CartStorageInterface::class);
        $storage->expects(self::once())->method('setForChannel')->with($channel, $cart);

        $result = (new CartTakeover($orders, $storage, $this->context($channel)))
            ->takeOver(new HandoverTicket('tok', 'FASHION_WEB'));

        self::assertSame($cart, $result);
    }

    public function testAnotherChannelIsRefusedAndNothingIsStored(): void
    {
        $storage = $this->createMock(CartStorageInterface::class);
        $storage->expects(self::never())->method('setForChannel');

        $this->expectFailure(
            HandoverFailure::ChannelMismatch,
            new CartTakeover($this->createStub(OrderRepositoryInterface::class), $storage, $this->context($this->channel('OTHER'))),
        );
    }

    public function testAMissingCartIsRefused(): void
    {
        $channel = $this->channel('FASHION_WEB');
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findCartByTokenValueAndChannel')->willReturn(null);

        $storage = $this->createMock(CartStorageInterface::class);
        $storage->expects(self::never())->method('setForChannel');

        $this->expectFailure(HandoverFailure::CartUnavailable, new CartTakeover($orders, $storage, $this->context($channel)));
    }

    public function testAnEmptyCartIsRefused(): void
    {
        $channel = $this->channel('FASHION_WEB');
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findCartByTokenValueAndChannel')->willReturn($this->cart(true));

        $storage = $this->createMock(CartStorageInterface::class);
        $storage->expects(self::never())->method('setForChannel');

        $this->expectFailure(HandoverFailure::CartUnavailable, new CartTakeover($orders, $storage, $this->context($channel)));
    }

    private function expectFailure(HandoverFailure $expected, CartTakeover $takeover): void
    {
        try {
            $takeover->takeOver(new HandoverTicket('tok', 'FASHION_WEB'));
            self::fail('The takeover should have been refused.');
        } catch (HandoverException $exception) {
            self::assertSame($expected, $exception->failure);
        }
    }

    private function channel(string $code): ChannelInterface
    {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn($code);

        return $channel;
    }

    private function cart(bool $empty): OrderInterface
    {
        $cart = $this->createStub(OrderInterface::class);
        $cart->method('isEmpty')->willReturn($empty);

        return $cart;
    }

    private function context(ChannelInterface $channel): ChannelContextInterface
    {
        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willReturn($channel);

        return $context;
    }
}
