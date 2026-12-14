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

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Baut die anonymisierte Liste der letzten Bestellungen — die Anonymisierung passiert hier, nicht im Frontend.
 *
 * Das Ergebnis liegt für `cacheTtl` Sekunden im Zwischenspeicher; wiederholte Aufrufe berühren
 * die Bestelltabelle nicht. Gibt es weniger Bestellungen als gewünscht, gibt es weniger Einträge:
 * Es wird nie aufgefüllt.
 */
final class RecentOrdersProvider
{
    public const MODE_COUNT = 'count';
    public const MODE_HOURS = 'hours';
    public const MAX_ENTRIES = 50;

    public function __construct(
        private readonly RecentOrderSource $source,
        private readonly ImageUrlResolver $images,
        private readonly CacheInterface $cache,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly string $mode,
        private readonly int $count,
        private readonly int $hours,
        private readonly int $cacheTtl,
    ) {
    }

    /**
     * @return list<array{city: string, product: string, image: ?string, age: array{unit: string, value: int}}>
     */
    public function forChannel(ChannelInterface $channel): array
    {
        $key = 'wsc_recent_orders_' . hash('sha256', (string) $channel->getCode() . '|' . $this->mode . '|' . $this->count . '|' . $this->hours);

        return $this->cache->get($key, function (ItemInterface $item) use ($channel): array {
            $item->expiresAfter($this->cacheTtl);

            return array_map(
                static fn (RecentOrder $order): array => $order->toArray(),
                $this->build($channel),
            );
        });
    }

    /**
     * @return list<RecentOrder>
     */
    private function build(ChannelInterface $channel): array
    {
        $now = $this->clock->now();
        $since = self::MODE_HOURS === $this->mode
            ? \DateTimeImmutable::createFromInterface($now)->modify(sprintf('-%d hours', $this->hours))
            : null;
        $wanted = self::MODE_HOURS === $this->mode ? self::MAX_ENTRIES : $this->count;

        // Some orders have no usable city or item; fetch a little more so that they do not shrink the list.
        $result = [];

        foreach ($this->source->fetch($channel, min(self::MAX_ENTRIES, $wanted * 2), $since) as $order) {
            $entry = $this->map($order, $now);

            if (null !== $entry) {
                $result[] = $entry;
            }

            if (\count($result) >= $wanted) {
                break;
            }
        }

        return $result;
    }

    private function map(OrderInterface $order, \DateTimeInterface $now): ?RecentOrder
    {
        $completedAt = $order->getCheckoutCompletedAt();
        $city = trim((string) $order->getShippingAddress()?->getCity());
        $item = $order->getItems()->first();

        if (null === $completedAt || '' === $city || false === $item) {
            return null;
        }

        $name = trim((string) ($item->getProductName() ?? $item->getProduct()?->getName()));

        if ('' === $name) {
            return null;
        }

        [$unit, $value] = RecentOrder::roundAge($now->getTimestamp() - $completedAt->getTimestamp());

        return new RecentOrder($city, $name, $this->imageOf($item->getProduct()), $unit, $value);
    }

    private function imageOf(?ProductInterface $product): ?string
    {
        if (null === $product) {
            return null;
        }

        try {
            $image = $product->getImagesByType('main')->first() ?: $product->getImages()->first();
            $path = false === $image ? null : $image->getPath();

            return \is_string($path) && '' !== $path ? $this->images->resolve($path) : null;
        } catch (\Throwable $e) {
            $this->logger->warning('Recent orders: product image could not be resolved.', ['exception' => $e::class]);

            return null;
        }
    }
}
