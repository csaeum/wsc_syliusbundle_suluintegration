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

namespace WSC\SyliusSuluIntegrationBundle\Tests\EventListener;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SyliusSuluIntegrationBundle\EventListener\ReturnToSuluListener;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverMarker;
use WSC\SyliusSuluIntegrationBundle\Handover\ReturnTargets;

#[CoversClass(ReturnToSuluListener::class)]
final class ReturnToSuluListenerTest extends TestCase
{
    private Session $session;
    private HandoverMarker $marker;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->marker = new HandoverMarker($stack);
    }

    public function testLeavingTheCheckoutForTheCartGoesBackToSulu(): void
    {
        $this->marker->set('SHOP_A');

        $response = $this->handle('sylius_shop_cart_summary', $this->listener());

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('https://a.test/cart', $response->headers->get('Location'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertNull($this->marker->get());
    }

    public function testAPurchaseGoesToTheSuluThankYouPageWithOnlyTheOrderNumber(): void
    {
        $this->marker->set('SHOP_A');
        $this->session->set('sylius_order_id', 42);

        $response = $this->handle('sylius_shop_order_thank_you', $this->listener($this->order('SHOP_A', '000000123')));

        self::assertSame('https://a.test/thanks?wsc_order=000000123', $response?->headers->get('Location'));
        self::assertNull($this->marker->get());
    }

    public function testTwoChannelsReturnToTheirOwnWebspace(): void
    {
        $this->marker->set('SHOP_B');
        $response = $this->handle('sylius_shop_cart_summary', $this->listener());

        self::assertSame('https://b.test/cart', $response?->headers->get('Location'));

        $this->marker->set('SHOP_B');
        $this->session->set('sylius_order_id', 7);
        $response = $this->handle('sylius_shop_order_thank_you', $this->listener($this->order('SHOP_B', '000000007')));

        self::assertSame('https://b.test/thanks?wsc_order=000000007', $response?->headers->get('Location'));
    }

    public function testAnOrderOfAnotherChannelIsNeverAnnounced(): void
    {
        $this->marker->set('SHOP_A');
        $this->session->set('sylius_order_id', 42);

        self::assertNull($this->handle('sylius_shop_order_thank_you', $this->listener($this->order('SHOP_B', '000000123'))));
        self::assertSame('SHOP_A', $this->marker->get());
    }

    public function testWithoutAThankYouUrlTheStorefrontPageStays(): void
    {
        $this->marker->set('SHOP_A');
        $this->session->set('sylius_order_id', 42);
        $listener = new ReturnToSuluListener(
            $this->marker,
            new ReturnTargets('https://a.test/cart', null),
            $this->createStub(OrderRepositoryInterface::class),
            new NullLogger(),
        );

        self::assertNull($this->handle('sylius_shop_order_thank_you', $listener));
    }

    public function testWithoutTheMarkerNothingHappens(): void
    {
        self::assertNull($this->handle('sylius_shop_cart_summary', $this->listener()));
        self::assertNull($this->handle('sylius_shop_order_thank_you', $this->listener($this->order('SHOP_A', '1'))));
    }

    public function testOtherRoutesAreLeftAlone(): void
    {
        $this->marker->set('SHOP_A');

        self::assertNull($this->handle('sylius_shop_checkout_address', $this->listener()));
        self::assertNull($this->handle('sylius_shop_homepage', $this->listener()));
        self::assertSame('SHOP_A', $this->marker->get());
    }

    public function testSubRequestsAreIgnored(): void
    {
        $this->marker->set('SHOP_A');
        $request = Request::create('/en_US/cart/');
        $request->attributes->set('_route', 'sylius_shop_cart_summary');
        $request->setSession($this->session);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST);

        $this->listener()->onKernelRequest($event);

        self::assertNull($event->getResponse());
    }

    private function handle(string $route, ReturnToSuluListener $listener): ?Response
    {
        $request = Request::create('/en_US/x');
        $request->attributes->set('_route', $route);
        $request->setSession($this->session);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        $listener->onKernelRequest($event);

        return $event->getResponse();
    }

    private function listener(?OrderInterface $order = null): ReturnToSuluListener
    {
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('find')->willReturn($order);

        return new ReturnToSuluListener(
            $this->marker,
            new ReturnTargets('https://a.test/cart', 'https://a.test/thanks', [
                'SHOP_B' => ['return_url' => 'https://b.test/cart', 'thank_you_url' => 'https://b.test/thanks'],
            ]),
            $orders,
            new NullLogger(),
        );
    }

    private function order(string $channelCode, string $number): OrderInterface
    {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn($channelCode);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getChannel')->willReturn($channel);
        $order->method('getNumber')->willReturn($number);

        return $order;
    }
}
