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
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyService;
use WSC\SyliusSuluIntegrationBundle\Security\RequestSigner;

/**
 * Stellt für die Sulu-Website einen Übergabe-Schlüssel aus (serverseitiger, signierter Aufruf).
 *
 * Der Aufruf kommt nie aus dem Browser. Er trägt Zeitstempel und Signatur in den Headern
 * `X-WSC-Timestamp` und `X-WSC-Signature`; ohne gültige Signatur wird nichts ausgestellt
 * und nichts über den Warenkorb verraten.
 */
final class IssueHandoverController
{
    private const MAX_FIELD_LENGTH = 255;

    /**
     * @param OrderRepositoryInterface<OrderInterface>     $orders
     * @param ChannelRepositoryInterface<ChannelInterface> $channels
     */
    public function __construct(
        private readonly RequestSigner $signer,
        private readonly HandoverKeyService $keys,
        private readonly OrderRepositoryInterface $orders,
        private readonly ChannelRepositoryInterface $channels,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $signed = $this->signer->isValid(
            $request->getMethod(),
            $request->getPathInfo(),
            $request->getContent(),
            (string) $request->headers->get('X-WSC-Timestamp', ''),
            (string) $request->headers->get('X-WSC-Signature', ''),
        );

        if (!$signed) {
            $this->logger->warning('Handover issue refused: invalid signature.');

            return $this->json(['error' => 'unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true);
        $cartToken = \is_array($payload) ? ($payload['cartToken'] ?? null) : null;
        $channelCode = \is_array($payload) ? ($payload['channelCode'] ?? null) : null;

        if (!$this->isValidField($cartToken) || !$this->isValidField($channelCode)) {
            return $this->json(['error' => 'invalid_request'], Response::HTTP_BAD_REQUEST);
        }

        $channel = $this->channels->findOneByCode($channelCode);
        $cart = $channel instanceof ChannelInterface
            ? $this->orders->findCartByTokenValueAndChannel($cartToken, $channel)
            : null;

        if (null === $cart || $cart->isEmpty()) {
            $this->logger->warning('Handover issue refused: cart not available.');

            return $this->json(['error' => 'cart_unavailable'], Response::HTTP_NOT_FOUND);
        }

        $key = $this->keys->issue($cartToken, $channelCode);

        return $this->json([
            'url' => $this->urls->generate('wsc_sylius_sulu_handover_redeem', ['key' => $key], UrlGeneratorInterface::ABSOLUTE_URL),
        ], Response::HTTP_CREATED);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private function isValidField(mixed $value): bool
    {
        return \is_string($value) && '' !== $value && \strlen($value) <= self::MAX_FIELD_LENGTH;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
