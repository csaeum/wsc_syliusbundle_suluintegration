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

namespace WSC\SyliusSuluIntegrationBundle\PriceBasis;

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Taxation\Resolver\TaxRateResolverInterface;

/**
 * Nennt je Variante, auf welcher Steuerbasis ihr Preis steht (#27).
 *
 * Es wird nichts berechnet und kein Betrag genannt: Die Antwort sagt nur, ob die Steuer im Preis
 * enthalten ist oder aufgeschlagen wird, und welcher Satz dafür in der Standardzone des Kanals gilt.
 * Der tatsächliche Satz steht erst mit der Lieferadresse fest — die Angabe ist deshalb ein Hinweis
 * für die Anzeige, keine Rechnungsgrundlage.
 */
final class PriceBasisProvider
{
    public function __construct(private readonly TaxRateResolverInterface $resolver)
    {
    }

    /**
     * @return array<string, array{taxCategory: ?string, rate: ?float, includedInPrice: ?bool}>
     */
    public function forProduct(ProductInterface $product, ChannelInterface $channel): array
    {
        $zone = $channel->getDefaultTaxZone();
        $result = [];

        foreach ($product->getVariants() as $variant) {
            if (!$variant instanceof ProductVariantInterface || null === $variant->getCode()) {
                continue;
            }

            $rate = null !== $zone ? $this->resolver->resolve($variant, ['zone' => $zone]) : null;

            $result[$variant->getCode()] = [
                'taxCategory' => $variant->getTaxCategory()?->getCode(),
                'rate' => null !== $rate ? (float) $rate->getAmount() : null,
                'includedInPrice' => null !== $rate ? $rate->isIncludedInPrice() : null,
            ];
        }

        return $result;
    }
}
