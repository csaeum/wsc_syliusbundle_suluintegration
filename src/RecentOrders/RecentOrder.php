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

/**
 * Ein Eintrag der Antwort — und damit die vollständige Liste dessen, was den Shop verlässt.
 *
 * Bewusst klein: Ort (nur die Stadt), Produktname, Produktbild und ein grob gerundeter
 * Zeitabstand. Es gibt kein Feld für Name, Adresse, Bestellnummer, Kennung oder genaue Zeit;
 * was hier nicht steht, kann auch nicht versehentlich ausgegeben werden.
 */
final readonly class RecentOrder
{
    /**
     * @param 'minutes'|'hours'|'days' $ageUnit
     */
    public function __construct(
        public string $city,
        public string $productName,
        public ?string $imageUrl,
        public string $ageUnit,
        public int $ageValue,
    ) {
    }

    /**
     * Rundet den Abstand so grob, dass sich eine Bestellung nicht über die Uhrzeit zuordnen lässt:
     * bis zu einer Stunde in Viertelstunden (mindestens 15), bis zu einem Tag in Stunden, sonst in Tagen.
     * Immer aufgerundet, die Angabe lautet also "höchstens".
     *
     * @return array{0: 'minutes'|'hours'|'days', 1: int}
     */
    public static function roundAge(int $seconds): array
    {
        $seconds = max(0, $seconds);

        if ($seconds <= 3600) {
            return ['minutes', max(15, (int) (ceil($seconds / 900) * 15))];
        }

        if ($seconds <= 86400) {
            return ['hours', (int) ceil($seconds / 3600)];
        }

        return ['days', (int) ceil($seconds / 86400)];
    }

    /**
     * @return array{city: string, product: string, image: ?string, age: array{unit: string, value: int}}
     */
    public function toArray(): array
    {
        return [
            'city' => $this->city,
            'product' => $this->productName,
            'image' => $this->imageUrl,
            'age' => ['unit' => $this->ageUnit, 'value' => $this->ageValue],
        ];
    }
}
