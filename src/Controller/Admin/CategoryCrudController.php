<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Field\ContentTranslationsField;
use App\Entity\Category;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends AbstractCrudController<Category>
 */
final class CategoryCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    /** Page détail : traductions lisibles (ADR 0013 § 8). */
    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        // Onglets (ADR 0013 § 8) : le français reste la référence (nom obligatoire, unique).
        yield FormField::addTab('Français (référence)');

        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield TextField::new('name', 'Nom')
            ->setColumns(6);

        yield TextField::new('slug', 'Slug')
            ->hideOnForm();

        yield IntegerField::new('position', 'Position')
            ->setColumns(3);

        yield Field::new('missingTranslations', 'Traductions')
            ->onlyOnIndex()
            ->setSortable(false)
            ->setTemplatePath('admin/field/translations_status.html.twig');

        yield FormField::addTab('Traductions');

        yield ContentTranslationsField::new('translations', false, ['name'], 100)
            ->onlyOnForms();

        yield ContentTranslationsField::new('translations', 'Traductions', ['name'], 100)
            ->onlyOnDetail();
    }
}
