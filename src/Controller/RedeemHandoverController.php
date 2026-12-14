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

namespace WSC\SyliusSuluIntegrationBundle\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SyliusSuluIntegrationBundle\Cart\CartTakeover;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverException;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyService;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverMarker;
use WSC\SyliusSuluIntegrationBundle\Handover\ReturnTargets;

/**
 * Einstiegspunkt der Storefront: löst den Schlüssel ein und schickt den Kunden in den Checkout.
 *
 * Gültig: Warenkorb wird zum aktiven Warenkorb der Sitzung, Weiterleitung in den Checkout.
 * Ungültig, abgelaufen, benutzt oder Warenkorb weg: Weiterleitung zurück zur Sulu-Website, deren
 * Adresse ausschliesslich aus der Konfiguration kommt — nie aus der Anfrage.
 */
final class RedeemHandoverController
{
    public function __construct(
        private readonly HandoverKeyService $keys,
        private readonly CartTakeover $takeover,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly ReturnTargets $targets,
        private readonly HandoverMarker $marker,
    ) {
    }

    public function __invoke(string $key): Response
    {
        try {
            $ticket = $this->keys->redeem($key);
            $cart = $this->takeover->takeOver($ticket);
            $this->marker->set($ticket->channelCode);
        } catch (HandoverException $exception) {
            // The key service already logs its own rejections; log the takeover reasons here.
            $this->logger->info('Handover not completed.', ['reason' => $exception->failure->value]);

            return $this->noStore(new RedirectResponse($this->failureUrl(), Response::HTTP_SEE_OTHER));
        }

        $checkout = $this->urls->generate('sylius_shop_checkout_start', [
            '_locale' => $cart->getLocaleCode(),
        ]);

        return $this->noStore(new RedirectResponse($checkout, Response::HTTP_SEE_OTHER));
    }

    private function failureUrl(): string
    {
        return ReturnTargets::withQuery($this->targets->cartUrl(), 'wsc_handover', 'failed');
    }

    private function noStore(RedirectResponse $response): RedirectResponse
    {
        // The key sits in the URL: never cache and never pass it on as a referrer.
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
