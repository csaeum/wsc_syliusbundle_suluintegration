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

use Liip\ImagineBundle\Imagine\Cache\CacheManager;

/**
 * Nutzt denselben Bildfilter wie die Shop-API, damit das Bild genauso aussieht wie dort.
 */
final class ImagineImageUrlResolver implements ImageUrlResolver
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly string $filter = 'sylius_original',
    ) {
    }

    public function resolve(string $path): ?string
    {
        try {
            return $this->cache->getBrowserPath($path, $this->filter);
        } catch (\Throwable) {
            // A missing image must never cost the whole answer.
            return null;
        }
    }
}
