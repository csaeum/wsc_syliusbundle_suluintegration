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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Handover;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverException;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverFailure;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyService;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyTable;

#[CoversClass(HandoverKeyService::class)]
#[CoversClass(HandoverKeyTable::class)]
#[CoversClass(HandoverException::class)]
final class HandoverKeyServiceTest extends TestCase
{
    private Connection $connection;
    private MockClock $clock;
    private HandoverKeyService $service;

    /** @var \ArrayObject<int, string> */
    private \ArrayObject $logged;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $schema = new Schema();
        HandoverKeyTable::define($schema);
        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->clock = new MockClock('2026-11-14 12:00:00 UTC');
        $this->logged = new \ArrayObject();

        $sink = $this->logged;
        $logger = new class ($sink) extends AbstractLogger {
            /** @param \ArrayObject<int, string> $sink */
            public function __construct(private readonly \ArrayObject $sink)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->sink->append($message . ' ' . json_encode($context, JSON_THROW_ON_ERROR));
            }
        };

        $this->service = new HandoverKeyService($this->connection, $this->clock, $logger, 300);
    }

    public function testAValidKeyReturnsTheBoundCart(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');

        $ticket = $this->service->redeem($key);

        self::assertSame('cart-token-1', $ticket->cartToken);
        self::assertSame('FASHION_WEB', $ticket->channelCode);
    }

    public function testASecondRedemptionOfTheSameKeyFails(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $this->service->redeem($key);

        $this->expectRejection(HandoverFailure::Used, $key);
    }

    public function testAnExpiredKeyFails(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $this->clock->sleep(301);

        $this->expectRejection(HandoverFailure::Expired, $key);
    }

    public function testAKeyIsStillValidJustBeforeExpiry(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $this->clock->sleep(299);

        self::assertSame('cart-token-1', $this->service->redeem($key)->cartToken);
    }

    public function testAManipulatedKeyFails(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $manipulated = substr($key, 0, -1) . ('A' === substr($key, -1) ? 'B' : 'A');

        $this->expectRejection(HandoverFailure::Unknown, $manipulated);
    }

    public function testAnEmptyKeyFails(): void
    {
        $this->expectRejection(HandoverFailure::Unknown, '');
    }

    public function testKeysAreUniqueAndLongEnough(): void
    {
        $a = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $b = $this->service->issue('cart-token-1', 'FASHION_WEB');

        self::assertNotSame($a, $b);
        self::assertGreaterThanOrEqual(43, strlen($a));
    }

    public function testTheKeyIsStoredOnlyAsHash(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');

        $stored = $this->connection->fetchOne('SELECT key_hash FROM ' . HandoverKeyTable::NAME);

        self::assertNotSame($key, $stored);
        self::assertSame(hash('sha256', $key), $stored);
    }

    public function testRejectionsAreLoggedWithoutTheKey(): void
    {
        $key = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $this->service->redeem($key);

        try {
            $this->service->redeem($key);
        } catch (HandoverException) {
        }

        self::assertCount(1, $this->logged);
        $entry = (string) $this->logged[0];
        self::assertStringContainsString('used', $entry);
        self::assertStringNotContainsString($key, $entry);
        self::assertStringNotContainsString(hash('sha256', $key), $entry);
        self::assertStringNotContainsString('cart-token-1', $entry);
    }

    public function testPurgeRemovesUsedAndExpiredKeysOnly(): void
    {
        $used = $this->service->issue('cart-token-1', 'FASHION_WEB');
        $this->service->redeem($used);
        $this->service->issue('cart-token-2', 'FASHION_WEB');
        $this->clock->sleep(301);
        $fresh = $this->service->issue('cart-token-3', 'FASHION_WEB');

        self::assertSame(2, $this->service->purge());
        self::assertSame('cart-token-3', $this->service->redeem($fresh)->cartToken);
    }

    public function testEmptyBindingIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service->issue('', 'FASHION_WEB');
    }

    public function testAZeroLifetimeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new HandoverKeyService($this->connection, $this->clock, new \Psr\Log\NullLogger(), 0);
    }

    private function expectRejection(HandoverFailure $expected, string $key): void
    {
        try {
            $this->service->redeem($key);
            self::fail('The key should have been rejected.');
        } catch (HandoverException $exception) {
            self::assertSame($expected, $exception->failure);
        }
    }
}
