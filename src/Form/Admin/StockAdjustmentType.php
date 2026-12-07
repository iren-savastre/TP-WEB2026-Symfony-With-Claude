<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Dto\Admin\StockAdjustmentData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<StockAdjustmentData>
 */
final class StockAdjustmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('delta', IntegerType::class, [
            'label' => 'Ajustement (positif pour ajouter, négatif pour retirer)',
            'attr' => ['min' => -StockAdjustmentData::LIMIT, 'max' => StockAdjustmentData::LIMIT, 'step' => 1],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => StockAdjustmentData::class]);
    }
}
