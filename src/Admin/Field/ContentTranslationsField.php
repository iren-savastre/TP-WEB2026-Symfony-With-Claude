<?php

declare(strict_types=1);

namespace App\Admin\Field;

use App\Form\Admin\ContentTranslationsType;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use EasyCorp\Bundle\EasyAdminBundle\Field\FieldTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Champ EasyAdmin des traductions du contenu (ADR 0013 § 8) : formulaire ContentTranslationsType,
 * page détail admin/field/translations.html.twig.
 *
 * Classe dédiée plutôt que Field::new() : pour une colonne Doctrine « json », EasyAdmin remplace un Field
 * générique par un ArrayField (CollectionType : allow_add, entry_type…), incompatible avec ce formulaire.
 */
final class ContentTranslationsField implements FieldInterface
{
    use FieldTrait;

    /**
     * @param list<string> $fields champs traduits (« name », « description »)
     */
    public static function new(string $propertyName, TranslatableInterface|string|bool|null $label = null, array $fields = ['name'], int $nameMaxLength = 150): self
    {
        return (new self())
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setTemplatePath('admin/field/translations.html.twig')
            ->setFormType(ContentTranslationsType::class)
            ->setFormTypeOptions(['fields' => $fields, 'name_max_length' => $nameMaxLength])
            ->setSortable(false);
    }
}
