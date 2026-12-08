<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Checkout\CheckoutData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CheckoutData>
 */
final class CheckoutType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fullName', TextType::class, ['label' => 'checkout.field.full_name', 'empty_data' => '', 'attr' => ['autocomplete' => 'name', 'maxlength' => 150]])
            ->add('street', TextType::class, ['label' => 'checkout.field.street', 'empty_data' => '', 'attr' => ['autocomplete' => 'address-line1', 'maxlength' => 255]])
            ->add('streetComplement', TextType::class, ['label' => 'checkout.field.street_complement', 'required' => false, 'attr' => ['autocomplete' => 'address-line2', 'maxlength' => 255]])
            ->add('postalCode', TextType::class, ['label' => 'checkout.field.postal_code', 'empty_data' => '', 'attr' => ['autocomplete' => 'postal-code', 'maxlength' => 10]])
            ->add('city', TextType::class, ['label' => 'checkout.field.city', 'empty_data' => '', 'attr' => ['autocomplete' => 'address-level2', 'maxlength' => 100]])
            ->add('countryCode', CountryType::class, [
                'label' => 'checkout.field.country',
                'alpha3' => false,
                'choice_translation_locale' => 'fr',
                'choice_filter' => static fn (?string $code): bool => \in_array($code, CheckoutData::DELIVERY_COUNTRIES, true),
                'empty_data' => '',
                'attr' => ['autocomplete' => 'country'],
            ])
            ->add('expectedTotalInCents', HiddenType::class, ['empty_data' => '0']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CheckoutData::class]);
    }
}
