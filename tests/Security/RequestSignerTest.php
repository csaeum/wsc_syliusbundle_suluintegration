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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

#[CoversClass(RequestSigner::class)]
final class RequestSignerTest extends TestCase
{
    private const SECRET = 'a-test-secret-that-is-long-enough-123';

    private MockClock $clock;
    private RequestSigner $signer;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-14 12:00:00 UTC');
        $this->signer = new RequestSigner(self::SECRET, $this->clock, 60);
    }

    public function testAValidSignatureIsAccepted(): void
    {
        $time = $this->clock->now()->getTimestamp();
        $signature = $this->signer->sign('POST', '/wsc/sulu/handover', '{"a":1}', $time);

        self::assertTrue($this->signer->isValid('POST', '/wsc/sulu/handover', '{"a":1}', (string) $time, $signature));
    }

    public function testAChangedBodyIsRejected(): void
    {
        $time = $this->clock->now()->getTimestamp();
        $signature = $this->signer->sign('POST', '/wsc/sulu/handover', '{"a":1}', $time);

        self::assertFalse($this->signer->isValid('POST', '/wsc/sulu/handover', '{"a":2}', (string) $time, $signature));
    }

    public function testAChangedPathOrMethodIsRejected(): void
    {
        $time = $this->clock->now()->getTimestamp();
        $signature = $this->signer->sign('POST', '/wsc/sulu/handover', '', $time);

        self::assertFalse($this->signer->isValid('POST', '/other', '', (string) $time, $signature));
        self::assertFalse($this->signer->isValid('GET', '/wsc/sulu/handover', '', (string) $time, $signature));
    }

    public function testAnOldTimestampIsRejected(): void
    {
        $time = $this->clock->now()->getTimestamp();
        $signature = $this->signer->sign('POST', '/p', '', $time);
        $this->clock->sleep(61);

        self::assertFalse($this->signer->isValid('POST', '/p', '', (string) $time, $signature));
    }

    public function testAFutureTimestampIsRejected(): void
    {
        $time = $this->clock->now()->getTimestamp() + 61;
        $signature = $this->signer->sign('POST', '/p', '', $time);

        self::assertFalse($this->signer->isValid('POST', '/p', '', (string) $time, $signature));
    }

    public function testAWrongSecretIsRejected(): void
    {
        $time = $this->clock->now()->getTimestamp();
        $other = new RequestSigner('another-secret-that-is-long-enough-99', $this->clock);
        $signature = $other->sign('POST', '/p', '', $time);

        self::assertFalse($this->signer->isValid('POST', '/p', '', (string) $time, $signature));
    }

    public function testGarbageTimestampsAndSignaturesAreRejected(): void
    {
        self::assertFalse($this->signer->isValid('POST', '/p', '', 'abc', 'x'));
        self::assertFalse($this->signer->isValid('POST', '/p', '', '', ''));
        self::assertFalse($this->signer->isValid('POST', '/p', '', (string) $this->clock->now()->getTimestamp(), ''));
    }

    public function testAShortSecretIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RequestSigner('short', $this->clock);
    }
}
