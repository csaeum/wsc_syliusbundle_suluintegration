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
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SyliusSuluIntegrationBundle\PriceBasis\PriceBasisProvider;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

/**
 * Steuerbasis der Preise eines Produkts für die Produktseite der Sulu-Website (#27).
 *
 * Nur für den serverseitigen, signierten Aufruf. Das Produkt steht im Pfad und nicht in der Query,
 * weil die Signatur nur den Pfad abdeckt: Eine Query könnte jemand unterschieben.
 * Die Antwort enthält keine Kundendaten und keine Beträge.
 */
final class PriceBasisController
{
    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channels
     * @param ProductRepositoryInterface<ProductInterface> $products
     */
    public function __construct(
        private readonly RequestSigner $signer,
        private readonly PriceBasisProvider $provider,
        private readonly ChannelRepositoryInterface $channels,
        private readonly ProductRepositoryInterface $products,
        private readonly LoggerInterface $logger,
        private readonly int $cacheTtl,
    ) {
    }

    public function __invoke(Request $request, string $channel, string $productCode): Response
    {
        $signed = $this->signer->isValid(
            $request->getMethod(),
            $request->getPathInfo(),
            $request->getContent(),
            (string) $request->headers->get('X-WSC-Timestamp', ''),
            (string) $request->headers->get('X-WSC-Signature', ''),
        );

        if (!$signed) {
            $this->logger->warning('Price basis refused: invalid signature.');

            return $this->json(['error' => 'unauthorized'], Response::HTTP_UNAUTHORIZED, false);
        }

        $found = $this->channels->findOneByCode($channel);
        $product = $found instanceof ChannelInterface ? $this->products->findOneByChannelAndCode($found, $productCode) : null;

        if (!$found instanceof ChannelInterface || !$product instanceof ProductInterface) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND, false);
        }

        return $this->json(['variants' => $this->provider->forProduct($product, $found)], Response::HTTP_OK, true);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status, bool $cacheable): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set(
            'Cache-Control',
            $cacheable ? sprintf('private, max-age=%d', $this->cacheTtl) : 'no-store, private',
        );

        return $response;
    }
}
