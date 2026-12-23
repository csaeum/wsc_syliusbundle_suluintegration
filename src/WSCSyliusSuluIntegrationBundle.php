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

namespace WSC\SyliusSuluIntegrationBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sylius-Seite der Sulu-Anbindung.
 *
 * Gegenstück zu `Sulu-Bundles/wsc_sulubundle_syliusheadless`: Hier liegt, was in
 * Sylius selbst passieren muss — allen voran die Übergabe des Warenkorbs an den
 * Checkout der Storefront, die die Shop-API allein nicht leisten kann (siehe
 * `docs/architecture.md`).
 *
 * Der Konfigurationsschlüssel lautet `wsc_sylius_sulu_integration`; Symfony leitet
 * ihn aus dem Bundle-Namen ab.
 */
class WSCSyliusSuluIntegrationBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('shared_secret')
                    ->info('Shared secret for signed calls from Sulu; set it via an environment variable, never in the repository.')
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('return_url')
                    ->info('Absolute URL of the Sulu cart page: target after an abort and after a failed handover. Never taken from the request.')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $v): bool => !self::isAbsoluteUrl($v))
                        ->thenInvalid('The return_url must be an absolute http(s) URL.')
                    ->end()
                ->end()
                ->scalarNode('thank_you_url')
                    ->info('Absolute URL of the Sulu thank-you page; the order number is appended as wsc_order. Without it the Sylius thank-you page stays.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $v): bool => null !== $v && !self::isAbsoluteUrl($v))
                        ->thenInvalid('The thank_you_url must be an absolute http(s) URL.')
                    ->end()
                ->end()
                ->arrayNode('channels')
                    ->info('Per channel code: its own return_url and thank_you_url, if the channels belong to different Sulu webspaces.')
                    ->useAttributeAsKey('channel_code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('return_url')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $v): bool => null !== $v && !self::isAbsoluteUrl($v))
                                    ->thenInvalid('The return_url must be an absolute http(s) URL.')
                                ->end()
                            ->end()
                            ->scalarNode('thank_you_url')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $v): bool => null !== $v && !self::isAbsoluteUrl($v))
                                    ->thenInvalid('The thank_you_url must be an absolute http(s) URL.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->integerNode('key_lifetime')
                    ->info('Lifetime of a handover key in seconds.')
                    ->defaultValue(300)
                    ->min(1)
                ->end()
                ->arrayNode('recent_orders')
                    ->info('Anonymized list of recent orders for the Sulu widget (#17).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->enumNode('mode')
                            ->info('"count": the last N orders; "hours": the orders of the last N hours (at most 50 either way).')
                            ->values(['count', 'hours'])
                            ->defaultValue('count')
                        ->end()
                        ->integerNode('count')->defaultValue(10)->min(1)->max(50)->end()
                        ->integerNode('hours')->defaultValue(24)->min(1)->max(720)->end()
                        ->integerNode('cache_ttl')
                            ->info('Seconds the answer is kept; repeated calls do not touch the order table.')
                            ->defaultValue(60)
                            ->min(10)
                            ->max(3600)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('search_webhook')
                    ->info('Reports changed products to the Sulu search (#8). Off while url and secret are empty. Set both via environment variables, never in the repository.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('url')
                            ->info('Absolute URL of POST /_wsc/search/products on the Sulu website. Checked when sending, so an environment variable works.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('secret')
                            ->info('Shared secret with the Sulu search webhook (WSC_SEARCH_WEBHOOK_SECRET there), at least 32 characters. Not the handover secret.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('timeout')
                            ->info('Seconds to wait for the Sulu website. The receiver fetches each product from the shop API, so allow a few seconds.')
                            ->defaultValue(10)
                            ->min(1)
                            ->max(60)
                        ->end()
                    ->end()
                ->end()
                ->integerNode('signature_tolerance')
                    ->info('Accepted clock difference of a signed call in seconds.')
                    ->defaultValue(60)
                    ->min(1)
                ->end()
            ->end();
    }

    /**
     * Registers the bundle migration with doctrine/migrations, so the shop picks it up.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('sylius_twig_hooks')) {
            // The switch sits below "enabled" on the general tab of the taxon form (#16).
            $switch = [
                'wsc_variant_listing' => [
                    'template' => '@WSCSyliusSuluIntegration/admin/taxon/variant_listing.html.twig',
                    'priority' => -100,
                ],
            ];

            $container->extension('sylius_twig_hooks', [
                'hooks' => [
                    'sylius_admin.taxon.update.content.sections.form.general' => $switch,
                    'sylius_admin.taxon.create.content.sections.form.general' => $switch,
                ],
            ]);
        }

        if (!$builder->hasExtension('doctrine_migrations')) {
            return;
        }

        $container->extension('doctrine_migrations', [
            'migrations_paths' => [
                'WSC\\SyliusSuluIntegrationBundle\\Migrations' => \dirname(__DIR__) . '/migrations',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        foreach (['shared_secret', 'return_url', 'thank_you_url', 'channels', 'key_lifetime', 'signature_tolerance'] as $key) {
            $container->parameters()->set('wsc_sylius_sulu_integration.' . $key, $config[$key]);
        }

        foreach (['enabled', 'mode', 'count', 'hours', 'cache_ttl'] as $key) {
            $container->parameters()->set('wsc_sylius_sulu_integration.recent_orders.' . $key, $config['recent_orders'][$key]);
        }

        foreach (['url', 'secret', 'timeout'] as $key) {
            $container->parameters()->set('wsc_sylius_sulu_integration.search_webhook.' . $key, $config['search_webhook'][$key]);
        }

        $container->import(\dirname(__DIR__) . '/config/services.yaml');
    }

    private static function isAbsoluteUrl(mixed $value): bool
    {
        return \is_string($value) && 1 === preg_match('#^https?://[^\s]+$#', $value);
    }
}
