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

namespace WSC\SyliusSuluIntegrationBundle\EventListener;

use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverMarker;
use WSC\SyliusSuluIntegrationBundle\Handover\ReturnTargets;

/**
 * Schickt einen Kunden, der aus Sulu kam, nach dem Checkout dorthin zurück (#8).
 *
 * - **Abbruch:** Die Warenkorbseite der Storefront ist für ihn das Zurück-Ziel aus dem Checkout.
 *   Sie führt zur Warenkorbseite in Sulu, wo der Warenkorb unverändert liegt.
 * - **Kauf:** Die Dankesseite der Storefront führt zur Dankesseite in Sulu, mit der Bestellnummer
 *   als einzigem Parameter — keine Namen, Adressen oder Mailadressen in der URL.
 *
 * Nur wer über die Übergabe kam (Markierung in der Sitzung), wird umgeleitet. Die Ziele stehen
 * in der Konfiguration, nie in der Anfrage.
 */
final class ReturnToSuluListener
{
    private const string ROUTE_CART = 'sylius_shop_cart_summary';
    private const string ROUTE_THANK_YOU = 'sylius_shop_order_thank_you';

    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private readonly HandoverMarker $marker,
        private readonly ReturnTargets $targets,
        private readonly OrderRepositoryInterface $orders,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Priority below the router (32): the matched route is known by then.
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $channel = $this->marker->get();

        if (null === $channel) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        $url = match ($route) {
            self::ROUTE_CART => $this->targets->cartUrl($channel),
            self::ROUTE_THANK_YOU => $this->thankYou($request->getSession()->get('sylius_order_id'), $channel),
            default => null,
        };

        if (null === $url) {
            return;
        }

        // The customer is back in Sulu: the marker has done its job.
        $this->marker->clear();

        $response = new RedirectResponse($url, Response::HTTP_SEE_OTHER);
        $response->headers->set('Cache-Control', 'no-store, private');
        $event->setResponse($response);
    }

    /**
     * Die Dankesseite in Sulu mit der Bestellnummer; null, wenn keine eingerichtet oder die Bestellung
     * nicht zu diesem Channel gehört (dann bleibt die Sylius-Seite wie sie ist).
     */
    private function thankYou(mixed $orderId, string $channel): ?string
    {
        $url = $this->targets->thankYouUrl($channel);

        if (null === $url || null === $orderId) {
            return null;
        }

        $order = $this->orders->find($orderId);

        if (!$order instanceof OrderInterface || $order->getChannel()?->getCode() !== $channel || null === $order->getNumber()) {
            $this->logger->info('Thank-you redirect skipped: order not found or in another channel.');

            return null;
        }

        return ReturnTargets::withQuery($url, 'wsc_order', $order->getNumber());
    }
}
