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

namespace WSC\SyliusSuluIntegrationBundle\Tests\RecentOrders;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\AddressInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use WSC\SyliusSuluIntegrationBundle\Controller\RecentOrdersController;
use WSC\SyliusSuluIntegrationBundle\RecentOrders\ImageUrlResolver;
use WSC\SyliusSuluIntegrationBundle\RecentOrders\RecentOrder;
use WSC\SyliusSuluIntegrationBundle\RecentOrders\RecentOrderSource;
use WSC\SyliusSuluIntegrationBundle\RecentOrders\RecentOrdersProvider;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

#[CoversClass(RecentOrder::class)]
#[CoversClass(RecentOrdersProvider::class)]
#[CoversClass(RecentOrdersController::class)]
final class RecentOrdersTest extends TestCase
{
    private const SECRET = 'a-test-secret-that-is-long-enough-123';
    private const NOW = '2026-11-15 12:00:00 UTC';

    /** @var list<OrderInterface> */
    private array $orders = [];
    private int $fetches = 0;
    private ?int $lastLimit = null;
    private ?\DateTimeImmutable $lastSince = null;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock(self::NOW);
        $this->orders = [];
        $this->fetches = 0;
    }

    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function ages(): iterable
    {
        yield 'seconds ago is at least 15 minutes' => [30, 'minutes', 15];
        yield 'just over 15 minutes rounds up' => [16 * 60, 'minutes', 30];
        yield 'exactly one hour stays minutes' => [3600, 'minutes', 60];
        yield 'one hour and a minute is two hours' => [3660, 'hours', 2];
        yield 'a full day' => [86400, 'hours', 24];
        yield 'a day and a bit is two days' => [86401, 'days', 2];
        yield 'negative clock skew' => [-500, 'minutes', 15];
    }

    #[DataProvider('ages')]
    public function testTheAgeIsRoundedUpCoarsely(int $seconds, string $unit, int $value): void
    {
        self::assertSame([$unit, $value], RecentOrder::roundAge($seconds));
    }

    public function testTheAnswerContainsOnlyCityProductImageAndAge(): void
    {
        $this->orders = [$this->order('Hamburg', 'Aurora Cap', 'a/b.jpg', '-20 minutes')];

        $entries = $this->provider()->forChannel($this->channel());

        self::assertSame([[
            'city' => 'Hamburg',
            'product' => 'Aurora Cap',
            'image' => 'https://shop.example/media/a/b.jpg',
            'age' => ['unit' => 'minutes', 'value' => 30],
        ]], $entries);
    }

    public function testNothingPersonalCanBeInTheAnswerEvenIfTheOrderCarriesIt(): void
    {
        $address = $this->createStub(AddressInterface::class);
        $address->method('getCity')->willReturn('Berlin');
        $address->method('getFirstName')->willReturn('Erika');
        $address->method('getLastName')->willReturn('Mustermann');
        $address->method('getStreet')->willReturn('Hauptstrasse 1');
        $address->method('getPostcode')->willReturn('10115');
        $order = $this->order('Berlin', 'Cap', null, '-1 hour', $address, '000000123');
        $this->orders = [$order];

        $json = json_encode($this->provider()->forChannel($this->channel()), JSON_THROW_ON_ERROR);

        foreach (['Erika', 'Mustermann', 'Hauptstrasse', '10115', '000000123'] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
    }

    public function testNoOrdersGiveAnEmptyListAndNoError(): void
    {
        self::assertSame([], $this->provider()->forChannel($this->channel()));
    }

    public function testFewerOrdersThanWantedAreNotPaddedAndUnusableOnesAreSkipped(): void
    {
        $this->orders = [
            $this->order('', 'No City', null, '-5 minutes'),
            $this->order('Köln', 'Cap', null, '-5 minutes'),
        ];

        $entries = $this->provider(count: 5)->forChannel($this->channel());

        self::assertCount(1, $entries);
        self::assertSame('Köln', $entries[0]['city']);
    }

    public function testTheCountIsRespected(): void
    {
        $this->orders = [
            $this->order('A', 'P1', null, '-1 minute'),
            $this->order('B', 'P2', null, '-2 minutes'),
            $this->order('C', 'P3', null, '-3 minutes'),
        ];

        self::assertCount(2, $this->provider(count: 2)->forChannel($this->channel()));
    }

    public function testHoursModeAsksOnlyForTheWindow(): void
    {
        $this->provider(mode: 'hours', hours: 6)->forChannel($this->channel());

        self::assertSame(RecentOrdersProvider::MAX_ENTRIES, $this->lastLimit);
        self::assertEquals(new \DateTimeImmutable('2026-11-15 06:00:00 UTC'), $this->lastSince);
    }

    public function testRepeatedCallsDoNotTouchTheOrderTable(): void
    {
        $provider = $this->provider();

        $provider->forChannel($this->channel());
        $provider->forChannel($this->channel());
        $provider->forChannel($this->channel());

        self::assertSame(1, $this->fetches);
    }

    public function testAnUnsignedCallIsRefusedAndRevealsNothing(): void
    {
        $this->orders = [$this->order('Hamburg', 'Cap', null, '-1 hour')];

        $response = $this->controller()(Request::create('/wsc/sulu/recent-orders/WEB'), 'WEB');

        self::assertSame(401, $response->getStatusCode());
        self::assertStringNotContainsString('Hamburg', (string) $response->getContent());
        self::assertSame(0, $this->fetches);
    }

    public function testASignedCallGetsTheListWithACacheHeader(): void
    {
        $this->orders = [$this->order('Hamburg', 'Cap', null, '-1 hour')];

        $response = $this->controller()($this->signedRequest('/wsc/sulu/recent-orders/WEB'), 'WEB');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Hamburg', json_decode((string) $response->getContent(), true)['orders'][0]['city']);
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertSame('60', $response->headers->getCacheControlDirective('max-age'));
    }

    public function testAnUnknownChannelAndADisabledFeatureAreNotFound(): void
    {
        self::assertSame(404, $this->controller()($this->signedRequest('/wsc/sulu/recent-orders/NOPE'), 'NOPE')->getStatusCode());
        self::assertSame(404, $this->controller(enabled: false)($this->signedRequest('/wsc/sulu/recent-orders/WEB'), 'WEB')->getStatusCode());
    }

    private function signedRequest(string $path): Request
    {
        $time = $this->clock->now()->getTimestamp();
        $request = Request::create($path);
        $request->headers->set('X-WSC-Timestamp', (string) $time);
        $request->headers->set('X-WSC-Signature', $this->signer()->sign('GET', $path, '', $time));

        return $request;
    }

    private function signer(): RequestSigner
    {
        return new RequestSigner(self::SECRET, $this->clock);
    }

    private function controller(bool $enabled = true): RecentOrdersController
    {
        $web = $this->channel();
        $channels = $this->createStub(ChannelRepositoryInterface::class);
        $channels->method('findOneByCode')->willReturnCallback(static fn (string $code) => 'WEB' === $code ? $web : null);

        return new RecentOrdersController($this->signer(), $this->provider(), $channels, new NullLogger(), $enabled, 60);
    }

    private function channel(): ChannelInterface
    {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');

        return $channel;
    }

    private function provider(string $mode = 'count', int $count = 10, int $hours = 24): RecentOrdersProvider
    {
        $source = new class ($this) implements RecentOrderSource {
            public function __construct(private readonly RecentOrdersTest $test)
            {
            }

            public function fetch(ChannelInterface $channel, int $limit, ?\DateTimeImmutable $since): array
            {
                return $this->test->record($limit, $since);
            }
        };
        $images = new class () implements ImageUrlResolver {
            public function resolve(string $path): ?string
            {
                return 'broken.jpg' === $path ? null : 'https://shop.example/media/' . $path;
            }
        };

        return new RecentOrdersProvider($source, $images, new ArrayAdapter(), $this->clock, new NullLogger(), $mode, $count, $hours, 60);
    }

    /**
     * @return list<OrderInterface>
     *
     * @internal Called by the anonymous source above
     */
    public function record(int $limit, ?\DateTimeImmutable $since): array
    {
        ++$this->fetches;
        $this->lastLimit = $limit;
        $this->lastSince = $since;

        return $this->orders;
    }

    private function order(string $city, string $product, ?string $imagePath, string $ago, ?AddressInterface $address = null, string $number = '000000001'): OrderInterface
    {
        if (null === $address) {
            $address = $this->createStub(AddressInterface::class);
            $address->method('getCity')->willReturn($city);
        }

        $image = $this->createStub(ProductImageInterface::class);
        $image->method('getPath')->willReturn($imagePath);
        $productModel = $this->createStub(ProductInterface::class);
        $productModel->method('getImagesByType')->willReturn(new ArrayCollection(null === $imagePath ? [] : [$image]));
        $productModel->method('getImages')->willReturn(new ArrayCollection());

        $item = $this->createStub(OrderItemInterface::class);
        $item->method('getProductName')->willReturn($product);
        $item->method('getProduct')->willReturn($productModel);

        $order = $this->createStub(OrderInterface::class);
        $order->method('getNumber')->willReturn($number);
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getItems')->willReturn(new ArrayCollection([$item]));
        $order->method('getCheckoutCompletedAt')->willReturn(\DateTime::createFromImmutable($this->clock->now()->modify($ago)));

        return $order;
    }
}
