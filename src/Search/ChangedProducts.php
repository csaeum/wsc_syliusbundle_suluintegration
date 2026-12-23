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

namespace WSC\SyliusSuluIntegrationBundle\Search;

/**
 * Sammelt die Codes der Produkte, die sich seit der letzten Meldung geändert haben (#8).
 *
 * Eine Änderung ergibt höchstens einen Eintrag je Code; ein gelöschtes Produkt steht nur unter
 * „entfernt“, auch wenn es im selben Vorgang noch geändert wurde.
 */
final class ChangedProducts
{
    /** @var array<string, true> */
    private array $updated = [];

    /** @var array<string, true> */
    private array $removed = [];

    public function markUpdated(string $code): void
    {
        if ('' === $code || isset($this->removed[$code])) {
            return;
        }

        $this->updated[$code] = true;
    }

    public function markRemoved(string $code): void
    {
        if ('' === $code) {
            return;
        }

        unset($this->updated[$code]);
        $this->removed[$code] = true;
    }

    public function isEmpty(): bool
    {
        return [] === $this->updated && [] === $this->removed;
    }

    /**
     * Gibt die gesammelten Codes zurück und leert den Sammler.
     *
     * @return array{updated: list<string>, removed: list<string>}
     */
    public function drain(): array
    {
        $updated = array_map('strval', array_keys($this->updated));
        $removed = array_map('strval', array_keys($this->removed));
        sort($updated);
        sort($removed);

        $this->updated = [];
        $this->removed = [];

        return ['updated' => $updated, 'removed' => $removed];
    }
}
