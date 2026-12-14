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

namespace WSC\SyliusSuluIntegrationBundle\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use WSC\SyliusSuluIntegrationBundle\WSCSyliusSuluIntegrationBundle;

/**
 * Das Bundle lässt sich laden: Konfiguration und Dienste kommen im Container an.
 */
#[CoversClass(WSCSyliusSuluIntegrationBundle::class)]
final class BundleTest extends TestCase
{
    public function testTheBundleLoadsIntoAContainer(): void
    {
        $container = new ContainerBuilder();

        // AbstractBundle lädt die Dienste über einen ContainerConfigurator, der die
        // Kernel-Parameter voraussetzt. Ausserhalb eines Kernels müssen sie gesetzt werden.
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.debug', true);
        $container->setParameter('kernel.project_dir', \dirname(__DIR__));
        $container->setParameter('kernel.build_dir', \sys_get_temp_dir());

        $bundle = new WSCSyliusSuluIntegrationBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);

        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), ['shared_secret' => str_repeat('s', 40), 'return_url' => 'https://example.test/warenkorb']);
        $container->getCompilerPassConfig()->setRemovingPasses([]);
        $container->compile();

        self::assertSame('wsc_sylius_sulu_integration', $extension->getAlias());
    }
}
