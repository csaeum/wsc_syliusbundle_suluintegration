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

namespace WSC\SyliusSuluIntegrationBundle\Api\Filter;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;

/**
 * Preisbereich aus dem Abfrageparameter `price[gte]` und `price[lte]`.
 *
 * Die Werte sind Beträge in der kleinsten Einheit des Channels (Cent), dieselbe Einheit wie
 * `price` in der Shop-API. Ungültige Eingaben werfen eine {@see InvalidArgumentException}, die
 * API Platform als 400 meldet: Ein Filter, der Fehler still übergeht, zeigt eine ungefilterte
 * Liste und sieht dabei richtig aus.
 */
final readonly class PriceRange
{
    public const string LOWER = 'gte';
    public const string UPPER = 'lte';

    /** Obergrenze der Eingabe: 12 Stellen reichen für jeden Preis und halten die Zahl im int-Bereich. */
    private const string AMOUNT_PATTERN = '/^\d{1,12}$/';

    private function __construct(
        public ?int $min,
        public ?int $max,
    ) {
    }

    /**
     * @throws InvalidArgumentException bei unbekanntem Operator, nicht ganzzahligem oder negativem Betrag
     *                                  und bei einer Untergrenze über der Obergrenze
     */
    public static function fromQuery(mixed $value): self
    {
        if (!\is_array($value) || [] === $value) {
            throw new InvalidArgumentException('The "price" filter expects "price[gte]" and/or "price[lte]" as whole numbers in cents.');
        }

        $min = null;
        $max = null;

        foreach ($value as $operator => $amount) {
            if (self::LOWER !== $operator && self::UPPER !== $operator) {
                throw new InvalidArgumentException(\sprintf('Unknown operator "%s" for the "price" filter; use "gte" or "lte".', \is_string($operator) ? $operator : '?'));
            }

            if (!\is_string($amount) && !\is_int($amount) || 1 !== \preg_match(self::AMOUNT_PATTERN, (string) $amount)) {
                throw new InvalidArgumentException(\sprintf('The value of "price[%s]" must be a whole number of cents, zero or more.', $operator));
            }

            self::LOWER === $operator ? $min = (int) $amount : $max = (int) $amount;
        }

        if (null !== $min && null !== $max && $min > $max) {
            throw new InvalidArgumentException('"price[gte]" must not be greater than "price[lte]".');
        }

        return new self($min, $max);
    }
}
