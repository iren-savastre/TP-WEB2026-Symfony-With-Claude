<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Field\ContentTranslationsField;
use App\Dto\Admin\StockAdjustmentData;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\ProductCondition;
use App\Form\Admin\StockAdjustmentType;
use App\Service\Catalog\Exception\StockAdjustmentException;
use App\Service\Catalog\StockAdjuster;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * @extends AbstractCrudController<Product>
 */
final class ProductCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly StockAdjuster $stockAdjuster,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('Produits')
            ->setPageTitle(Crud::PAGE_INDEX, 'Catalogue : produits')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'brand', 'slug'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        $ajusterStock = Action::new('ajusterStock', 'Ajuster le stock', 'fa fa-boxes-stacked')
            ->linkToCrudAction('ajusterStock');

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $ajusterStock)
            ->add(Crud::PAGE_DETAIL, $ajusterStock);
    }

    /**
     * Ajustement relatif du stock (delta signé) : jamais d'écriture absolue (ADR 0006).
     *
     * @param AdminContext<Product> $context
     */
    #[AdminRoute(path: '/{entityId}/ajuster-stock', name: 'ajuster_stock', options: ['methods' => ['GET', 'POST']])]
    public function ajusterStock(AdminContext $context): Response
    {
        $product = $context->getEntity()->getInstance();
        \assert($product instanceof Product);

        $form = $this->createForm(StockAdjustmentType::class, new StockAdjustmentData());
        $form->handleRequest($context->getRequest());

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            \assert(null !== $data->delta);

            try {
                $stock = $this->stockAdjuster->adjust($product, $data->delta);
                $this->addFlash('success', \sprintf('Stock de « %s » ajusté de %+d : %d en stock.', $product->getName(), $data->delta, $stock));

                return $this->redirect($this->urlFor(Action::DETAIL, $product));
            } catch (StockAdjustmentException $e) {
                $this->addFlash('danger', $e->getMessage());

                return $this->redirect($this->urlFor('ajusterStock', $product));
            }
        }

        return $this->render('admin/product/ajuster_stock.html.twig', [
            'product' => $product,
            'form' => $form,
            'detailUrl' => $this->urlFor(Action::DETAIL, $product),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function urlFor(string $action, Product $product): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction($action)
            ->setEntityId($product->getId()->toRfc4122())
            ->generateUrl();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('family', 'Famille')->setChoices(InstrumentFamily::cases()))
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(ChoiceFilter::new('condition', 'État')->setChoices(ProductCondition::cases()))
            ->add(BooleanFilter::new('active', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        // Onglets (ADR 0013 § 8) : le français reste la référence (nom et description obligatoires).
        yield FormField::addTab('Français (référence)');

        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield TextField::new('name', 'Nom')
            ->setColumns(6);

        yield TextField::new('slug', 'Slug')
            ->hideOnForm()
            ->hideOnIndex();

        yield ChoiceField::new('family', 'Famille')
            ->setFormType(EnumType::class)
            ->setFormTypeOption('class', InstrumentFamily::class)
            ->setFormTypeOption('choice_label', static fn (InstrumentFamily $family): TranslatableInterface => $family)
            ->setColumns(3);

        yield AssociationField::new('category', 'Catégorie')
            ->setColumns(3);

        yield TextField::new('brand', 'Marque')
            ->setColumns(6)
            ->hideOnIndex();

        yield IntegerField::new('yearOfManufacture', 'Année de fabrication')
            ->setColumns(3)
            ->hideOnIndex();

        yield ChoiceField::new('condition', 'État')
            ->setFormType(EnumType::class)
            ->setFormTypeOption('class', ProductCondition::class)
            ->setFormTypeOption('choice_label', static fn (ProductCondition $condition): TranslatableInterface => $condition)
            ->setColumns(3);

        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setStoredAsCents(true)
            ->setFormTypeOption('input', 'integer')
            ->setCurrency('EUR')
            ->setColumns(3);

        // Stock : saisi uniquement à la création, lecture seule ailleurs.
        // Jamais éditable : une écriture absolue pendant un paiement ferait perdre le décrément (ADR 0006).
        yield IntegerField::new('stock', 'Stock')
            ->onlyWhenCreating()
            ->setColumns(3);

        yield IntegerField::new('stock', 'Stock')
            ->onlyOnIndex();

        yield IntegerField::new('stock', 'Stock')
            ->onlyOnDetail()
            ->setColumns(3);

        yield BooleanField::new('active', 'Actif')
            ->setColumns(3);

        yield TextareaField::new('description', 'Description')
            ->setNumOfRows(8)
            ->hideOnIndex();

        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('/uploads/products')
            ->hideOnForm();

        yield TextField::new('imageFile', 'Fichier image')
            ->setFormType(VichImageType::class)
            ->onlyOnForms()
            ->setRequired(false)
            ->setHelp('JPEG, PNG ou WebP, 2 Mo maximum.');

        yield DateTimeField::new('updatedAt', 'Mis à jour le')
            ->hideOnForm()
            ->hideOnIndex();

        yield Field::new('missingTranslations', 'Traductions')
            ->onlyOnIndex()
            ->setSortable(false)
            ->setTemplatePath('admin/field/translations_status.html.twig');

        yield FormField::addTab('Traductions');

        yield ContentTranslationsField::new('translations', false, ['name', 'description'], 150)
            ->onlyOnForms();

        yield ContentTranslationsField::new('translations', 'Traductions', ['name', 'description'], 150)
            ->onlyOnDetail();
    }
}
