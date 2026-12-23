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

namespace WSC\SyliusSuluIntegrationBundle\Tests\Search;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WSC\SyliusSuluIntegrationBundle\Search\ChangedProducts;
use WSC\SyliusSuluIntegrationBundle\Search\SearchNotifier;

#[CoversClass(SearchNotifier::class)]
#[CoversClass(ChangedProducts::class)]
final class SearchNotifierTest extends TestCase
{
    private const SECRET = 'a-search-secret-that-is-long-enough-1234';
    private const URL = 'https://sulu.example.test/_wsc/search/products';

    private ChangedProducts $changes;

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    private array $requests = [];

    /** @var list<string> */
    private array $logs = [];

    protected function setUp(): void
    {
        $this->changes = new ChangedProducts();
        $this->requests = [];
        $this->logs = [];
    }

    public function testItSendsOneSignedMessageForSeveralChanges(): void
    {
        $notifier = $this->notifier([new MockResponse('{}', ['http_code' => 200])]);
        $this->changes->markUpdated('Winter_Cap');
        $this->changes->markUpdated('Beach_Cap');
        $this->changes->markRemoved('Old_Mug');

        $notifier->flush();

        self::assertCount(1, $this->requests);
        $request = $this->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame(self::URL, $request['url']);
        self::assertSame('{"updated":["Beach_Cap","Winter_Cap"],"removed":["Old_Mug"]}', $request['body']);
        self::assertSame('1790000000', $request['headers']['x-wsc-timestamp']);
        // Rechnung der Gegenstelle (WebhookSignature::sign im Sulu-Bundle), unabhängig nachgerechnet
        self::assertSame(
            hash_hmac('sha256', '1790000000.{"updated":["Beach_Cap","Winter_Cap"],"removed":["Old_Mug"]}', self::SECRET),
            $request['headers']['x-wsc-signature'],
        );
        self::assertTrue($this->changes->isEmpty());
    }

    public function testNothingIsSentWithoutChanges(): void
    {
        $this->notifier([])->flush();

        self::assertSame([], $this->requests);
    }

    public function testNothingIsSentAndNothingFailsWhenNotConfigured(): void
    {
        $notifier = $this->notifier([], null, null);
        $this->changes->markUpdated('A');

        self::assertFalse($notifier->isConfigured());
        $notifier->flush();

        self::assertSame([], $this->requests);
        self::assertSame([], $this->logs);
    }

    public function testAShortSecretIsLoggedOnceAndNothingIsSent(): void
    {
        $notifier = $this->notifier([], self::URL, 'too-short');
        $this->changes->markUpdated('A');
        $notifier->flush();
        $this->changes->markUpdated('B');
        $notifier->flush();

        self::assertSame([], $this->requests);
        self::assertCount(1, $this->logs);
        self::assertStringNotContainsString('too-short', $this->logs[0]);
    }

    public function testABadGatewayIsRetriedOnce(): void
    {
        $notifier = $this->notifier([new MockResponse('', ['http_code' => 502]), new MockResponse('{}', ['http_code' => 200])]);
        $this->changes->markUpdated('A');

        $notifier->flush();

        self::assertCount(2, $this->requests);
    }

    public function testASetupErrorIsNotRetriedAndNeverThrows(): void
    {
        $notifier = $this->notifier([new MockResponse('', ['http_code' => 401])]);
        $this->changes->markUpdated('A');

        $notifier->flush();

        self::assertCount(1, $this->requests);
        self::assertCount(1, $this->logs);
        self::assertStringNotContainsString(self::SECRET, $this->logs[0]);
        self::assertStringNotContainsString(self::URL, $this->logs[0]);
    }

    public function testAnUnreachableCounterpartDoesNotThrow(): void
    {
        $notifier = $this->notifier([
            new MockResponse('', ['error' => 'connection refused']),
            new MockResponse('', ['error' => 'connection refused']),
        ]);
        $this->changes->markUpdated('A');

        $notifier->flush();

        self::assertCount(2, $this->requests);
        self::assertCount(2, $this->logs);
    }

    public function testLargeMessagesAreSplit(): void
    {
        $notifier = $this->notifier([new MockResponse('{}'), new MockResponse('{}'), new MockResponse('{}')]);
        for ($i = 0; $i < 250; ++$i) {
            $this->changes->markUpdated(sprintf('P_%03d', $i));
        }

        $notifier->flush();

        self::assertCount(3, $this->requests);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function notifier(array $responses, ?string $url = self::URL, ?string $secret = self::SECRET): SearchNotifier
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $headers = [];
            foreach ($options['headers'] as $line) {
                [$name, $value] = explode(': ', $line, 2);
                $headers[strtolower($name)] = $value;
            }
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => (string) $options['body']];

            return array_shift($responses) ?? new MockResponse('{}');
        });

        $logger = new class ($this->logs) extends AbstractLogger {
            /** @param list<string> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logs[] = (string) $message . ' ' . json_encode($context);
            }
        };

        return new SearchNotifier($this->changes, $client, new MockClock('@1790000000'), $url, $secret, 3, $logger);
    }
}
