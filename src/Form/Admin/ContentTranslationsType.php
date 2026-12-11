<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\ContentTranslations;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Saisie des traductions du contenu dans le back-office (ADR 0013 § 8) : un bloc par langue d'AppLocale
 * sauf le français (référence, saisi dans les champs habituels). Données = tableau
 * [langue => [champ => texte]] écrit tel quel par le composant Form ; setTranslations() normalise.
 *
 * Pas de contrainte de formulaire : celles de l'entité (Assert\All + Assert\Collection sur « translations »)
 * s'appliquent à la soumission et s'affichent sous le champ fautif (sinon chaque erreur apparaîtrait deux fois).
 *
 * @extends AbstractType<array<string, array<string, string|null>>>
 */
final class ContentTranslationsType extends AbstractType
{
    private const string HELP = 'Facultatif. Un champ vide s\'affiche en français sur le site.';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<string> $fields */
        $fields = $options['fields'];
        /** @var int $nameMaxLength */
        $nameMaxLength = $options['name_max_length'];

        foreach (ContentTranslations::locales() as $locale) {
            $block = $builder->create($locale->value, FormType::class, [
                'label' => $locale->nativeName(),
                'required' => false,
                // Parent sans data_class : le composant Form lit et écrit [en][name] dans le tableau.
            ]);

            if (\in_array('name', $fields, true)) {
                $block->add('name', TextType::class, [
                    'label' => 'Nom',
                    'required' => false,
                    'help' => self::HELP,
                    'attr' => ['maxlength' => $nameMaxLength, 'lang' => $locale->value],
                ]);
            }
            if (\in_array('description', $fields, true)) {
                $block->add('description', TextareaType::class, [
                    'label' => 'Description',
                    'required' => false,
                    'help' => self::HELP,
                    'attr' => ['rows' => 6, 'lang' => $locale->value],
                ]);
            }

            $builder->add($block);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'fields' => ['name'],
            'name_max_length' => 150,
            'required' => false,
            'label' => false,
        ]);
        $resolver->setAllowedTypes('fields', 'string[]');
        $resolver->setAllowedValues('fields', static fn (array $fields): bool => [] !== $fields && [] === array_diff($fields, ['name', 'description']));
        $resolver->setAllowedTypes('name_max_length', 'int');
    }
}
