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
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SyliusSuluIntegrationBundle\RecentOrders\RecentOrdersProvider;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

/**
 * Anonymisierte Liste der letzten Bestellungen für das Widget der Sulu-Website (#17).
 *
 * Nur für den serverseitigen, signierten Aufruf der Sulu-Website: Die Liste ist anonymisiert,
 * gehört aber trotzdem nicht in die Hände beliebiger Dritter (Gegenprüfung durch Abgleich
 * mit der Kundenschaft). Ohne gültige Signatur wird nichts verraten.
 */
final class RecentOrdersController
{
    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channels
     */
    public function __construct(
        private readonly RequestSigner $signer,
        private readonly RecentOrdersProvider $provider,
        private readonly ChannelRepositoryInterface $channels,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly int $cacheTtl,
    ) {
    }

    public function __invoke(Request $request, string $channel): Response
    {
        $signed = $this->signer->isValid(
            $request->getMethod(),
            $request->getPathInfo(),
            $request->getContent(),
            (string) $request->headers->get('X-WSC-Timestamp', ''),
            (string) $request->headers->get('X-WSC-Signature', ''),
        );

        if (!$signed) {
            $this->logger->warning('Recent orders refused: invalid signature.');

            return $this->json(['error' => 'unauthorized'], Response::HTTP_UNAUTHORIZED, false);
        }

        $found = $this->enabled ? $this->channels->findOneByCode($channel) : null;

        if (!$found instanceof ChannelInterface) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND, false);
        }

        return $this->json(['orders' => $this->provider->forChannel($found)], Response::HTTP_OK, true);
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
