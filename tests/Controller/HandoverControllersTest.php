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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Core\Storage\CartStorageInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SyliusSuluIntegrationBundle\Cart\CartTakeover;
use WSC\SyliusSuluIntegrationBundle\Controller\IssueHandoverController;
use WSC\SyliusSuluIntegrationBundle\Controller\RedeemHandoverController;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyService;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyTable;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverMarker;
use WSC\SyliusSuluIntegrationBundle\Handover\ReturnTargets;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

#[CoversClass(IssueHandoverController::class)]
#[CoversClass(RedeemHandoverController::class)]
#[CoversClass(HandoverMarker::class)]
#[CoversClass(ReturnTargets::class)]
final class HandoverControllersTest extends TestCase
{
    private const SECRET = 'a-test-secret-that-is-long-enough-123';
    private const RETURN_URL = 'https://sulu.example.test/warenkorb';
    private const PATH = '/wsc/sulu/handover';

    private MockClock $clock;
    private HandoverKeyService $keys;
    private RequestSigner $signer;
    private ChannelInterface $channel;
    private OrderInterface $cart;
    private bool $cartExists = true;
    private int $stored = 0;
    private HandoverMarker $marker;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->createSchema($connection);

        $this->clock = new MockClock('2026-11-14 12:00:00 UTC');
        $stack = new RequestStack();
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack->push($request);
        $this->marker = new HandoverMarker($stack);
        $this->keys = new HandoverKeyService($connection, $this->clock, new NullLogger(), 300);
        $this->signer = new RequestSigner(self::SECRET, $this->clock, 60);

        $this->channel = $this->createStub(ChannelInterface::class);
        $this->channel->method('getCode')->willReturn('FASHION_WEB');

        $this->cart = $this->createStub(OrderInterface::class);
        $this->cart->method('isEmpty')->willReturn(false);
        $this->cart->method('getLocaleCode')->willReturn('en_US');
    }

    public function testASignedCallIssuesAUrlThatLeadsIntoTheCheckout(): void
    {
        $response = $this->issue($this->signedRequest(['cartToken' => 'tok', 'channelCode' => 'FASHION_WEB']));

        self::assertSame(201, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $url = (string) $data['url'];
        self::assertStringStartsWith('https://shop.test' . self::PATH . '/', $url);

        $redeem = $this->redeem(substr($url, strlen('https://shop.test' . self::PATH . '/')));

        self::assertSame(303, $redeem->getStatusCode());
        self::assertSame('/en_US/checkout/', $redeem->headers->get('Location'));
        self::assertSame(1, $this->stored);
        self::assertSame('FASHION_WEB', $this->marker->get());
        self::assertSame('no-referrer', $redeem->headers->get('Referrer-Policy'));
        self::assertStringContainsString('no-store', (string) $redeem->headers->get('Cache-Control'));
    }

    public function testTheSameKeyCannotBeUsedTwice(): void
    {
        $key = $this->keys->issue('tok', 'FASHION_WEB');

        self::assertSame('/en_US/checkout/', $this->redeem($key)->headers->get('Location'));

        $second = $this->redeem($key);

        self::assertSame(self::RETURN_URL . '?wsc_handover=failed', $second->headers->get('Location'));
        self::assertSame(1, $this->stored);
    }

    public function testAnUnknownKeyGoesBackToSuluWithAHint(): void
    {
        $response = $this->redeem('does-not-exist');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(self::RETURN_URL . '?wsc_handover=failed', $response->headers->get('Location'));
        self::assertSame(0, $this->stored);
        self::assertNull($this->marker->get());
    }

    public function testAnExpiredKeyGoesBackToSulu(): void
    {
        $key = $this->keys->issue('tok', 'FASHION_WEB');
        $this->clock->sleep(301);

        self::assertSame(self::RETURN_URL . '?wsc_handover=failed', $this->redeem($key)->headers->get('Location'));
        self::assertSame(0, $this->stored);
    }

    public function testAVanishedCartGoesBackToSulu(): void
    {
        $key = $this->keys->issue('tok', 'FASHION_WEB');
        $this->cartExists = false;

        self::assertSame(self::RETURN_URL . '?wsc_handover=failed', $this->redeem($key)->headers->get('Location'));
        self::assertSame(0, $this->stored);
    }

    public function testTheReturnTargetNeverComesFromTheRequest(): void
    {
        $response = $this->redeem('nope');

        self::assertStringStartsWith(self::RETURN_URL, (string) $response->headers->get('Location'));
    }

    public function testAnUnsignedCallIsRefused(): void
    {
        $request = Request::create(self::PATH, 'POST', [], [], [], [], '{"cartToken":"tok","channelCode":"FASHION_WEB"}');

        self::assertSame(401, $this->issue($request)->getStatusCode());
    }

    public function testATamperedBodyIsRefused(): void
    {
        $request = $this->signedRequest(['cartToken' => 'tok', 'channelCode' => 'FASHION_WEB']);
        $tampered = Request::create(self::PATH, 'POST', [], [], [], [], '{"cartToken":"other","channelCode":"FASHION_WEB"}');
        $tampered->headers->replace($request->headers->all());

        self::assertSame(401, $this->issue($tampered)->getStatusCode());
    }

    public function testAnUnknownCartIsNotIssuedAKey(): void
    {
        $this->cartExists = false;

        $response = $this->issue($this->signedRequest(['cartToken' => 'tok', 'channelCode' => 'FASHION_WEB']));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testMalformedBodiesAreRefused(): void
    {
        self::assertSame(400, $this->issue($this->signedRaw('not json'))->getStatusCode());
        self::assertSame(400, $this->issue($this->signedRaw('{"cartToken":1,"channelCode":"X"}'))->getStatusCode());
        self::assertSame(400, $this->issue($this->signedRaw('{"cartToken":"","channelCode":"X"}'))->getStatusCode());
        self::assertSame(400, $this->issue($this->signedRaw(sprintf('{"cartToken":"%s","channelCode":"X"}', str_repeat('a', 300))))->getStatusCode());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function signedRequest(array $payload): Request
    {
        return $this->signedRaw(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function signedRaw(string $body): Request
    {
        $time = $this->clock->now()->getTimestamp();
        $request = Request::create(self::PATH, 'POST', [], [], [], [], $body);
        $request->headers->set('X-WSC-Timestamp', (string) $time);
        $request->headers->set('X-WSC-Signature', $this->signer->sign('POST', self::PATH, $body, $time));

        return $request;
    }

    private function issue(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $channels = $this->createStub(ChannelRepositoryInterface::class);
        $channels->method('findOneByCode')->willReturn($this->channel);

        $controller = new IssueHandoverController(
            $this->signer,
            $this->keys,
            $this->orders(),
            $channels,
            $this->urls(),
            new NullLogger(),
        );

        return $controller($request);
    }

    private function redeem(string $key): \Symfony\Component\HttpFoundation\Response
    {
        $storage = $this->createStub(CartStorageInterface::class);
        $storage->method('setForChannel')->willReturnCallback(function (): void {
            ++$this->stored;
        });

        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willReturn($this->channel);

        $controller = new RedeemHandoverController(
            $this->keys,
            new CartTakeover($this->orders(), $storage, $context),
            $this->urls(),
            new NullLogger(),
            new ReturnTargets(self::RETURN_URL, null),
            $this->marker,
        );

        return $controller($key);
    }

    /**
     * @return OrderRepositoryInterface<OrderInterface>
     */
    private function orders(): OrderRepositoryInterface
    {
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findCartByTokenValueAndChannel')->willReturn($this->cartExists ? $this->cart : null);

        return $orders;
    }

    private function urls(): UrlGeneratorInterface
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters = [], int $type = UrlGeneratorInterface::ABSOLUTE_PATH): string => match ($name) {
                'wsc_sylius_sulu_handover_redeem' => 'https://shop.test' . self::PATH . '/' . $parameters['key'],
                default => '/' . $parameters['_locale'] . '/checkout/',
            },
        );

        return $urls;
    }

    private function createSchema(Connection $connection): void
    {
        $schema = new Schema();
        HandoverKeyTable::define($schema);
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
