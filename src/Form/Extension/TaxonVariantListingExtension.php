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

namespace WSC\SyliusSuluIntegrationBundle\Form\Extension;

use Sylius\Bundle\AdminBundle\Form\Type\TaxonType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Fügt dem Taxon-Formular der Administration den Schalter "Variantenlisting" hinzu.
 */
final class TaxonVariantListingExtension extends AbstractTypeExtension
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('variantListing', CheckboxType::class, [
            'required' => false,
            'label' => 'wsc_sylius_sulu_integration.form.taxon.variant_listing',
            'help' => 'wsc_sylius_sulu_integration.form.taxon.variant_listing_help',
        ]);
    }

    public static function getExtendedTypes(): iterable
    {
        return [TaxonType::class];
    }
}
