<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Service\Admin\AdminAuditLogger;
use App\Service\Order\AdminOrderTransitions;
use App\Service\Order\Exception\OrderTransitionException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Commandes : lecture seule. Le statut ne change que par les transitions du workflow
 * « order_process » (expédier, annuler, rembourser), en POST avec jeton CSRF.
 *
 * @extends AbstractCrudController<Order>
 */
final class OrderCrudController extends AbstractCrudController
{
    private const string CSRF_TOKEN_ID = 'admin_order_transition';

    public function __construct(
        private readonly AdminOrderTransitions $adminTransitions,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly AdminAuditLogger $audit,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('Commandes')
            ->setPageTitle(Crud::PAGE_INDEX, 'Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['reference', 'customerEmail'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);

        $definitions = [
            ['expedier', 'Expédier', 'fa fa-truck', OrderTransition::Ship],
            ['annuler', 'Annuler la commande', 'fa fa-ban', OrderTransition::Cancel],
            ['rembourser', 'Rembourser', 'fa fa-rotate-left', OrderTransition::Refund],
        ];

        foreach ($definitions as [$name, $label, $icon, $transition]) {
            $action = Action::new($name, $label, $icon)
                ->linkToUrl(fn (Order $order): string => $this->transitionUrl($name, $order))
                ->renderAsForm()
                ->displayIf(fn (Order $order): bool => $this->adminTransitions->canApply($order, $transition));

            $actions->add(Crud::PAGE_DETAIL, $action);
        }

        return $actions;
    }

    public function configureFilters(Filters $filters): Filters
    {
        $valeurs = array_map(static fn (OrderStatus $statut): string => $statut->value, $this->statusChoices());

        return $filters->add(ChoiceFilter::new('status', 'Statut')->setChoices($valeurs));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');

        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield ChoiceField::new('status', 'Statut')
            ->setChoices($this->statusChoices())
            ->renderAsBadges();

        yield AssociationField::new('user', 'Client')
            ->setCrudController(UserCrudController::class);

        yield EmailField::new('customerEmail', 'E-mail')
            ->hideOnIndex();

        // Langue de la commande : les noms des lignes sont copiés dans cette langue (ADR 0013 § 6).
        yield ChoiceField::new('locale', 'Langue')
            ->setChoices(array_combine(
                array_map(static fn (AppLocale $l): string => $l->nativeName().' ('.$l->value.')', AppLocale::cases()),
                AppLocale::cases(),
            ));

        yield MoneyField::new('totalInCents', 'Total TTC')
            ->setStoredAsCents(true)
            ->setCurrency('EUR');

        yield Field::new('shippingAddress', 'Adresse de livraison')
            ->onlyOnDetail()
            ->setTemplatePath('admin/field/shipping_address.html.twig');

        yield Field::new('items', 'Lignes de la commande')
            ->onlyOnDetail()
            ->setTemplatePath('admin/field/order_items.html.twig');

        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('paidAt', 'Payée le')
            ->onlyOnDetail();
        yield DateTimeField::new('shippedAt', 'Expédiée le')
            ->onlyOnDetail();
    }

    /** @param AdminContext<Order> $context */
    #[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['POST']])]
    public function expedier(AdminContext $context): RedirectResponse
    {
        return $this->transition($context, OrderTransition::Ship, 'Commande %s expédiée.');
    }

    /** @param AdminContext<Order> $context */
    #[AdminRoute(path: '/{entityId}/annuler', name: 'annuler', options: ['methods' => ['POST']])]
    public function annuler(AdminContext $context): RedirectResponse
    {
        return $this->transition($context, OrderTransition::Cancel, 'Commande %s annulée.');
    }

    /** @param AdminContext<Order> $context */
    #[AdminRoute(path: '/{entityId}/rembourser', name: 'rembourser', options: ['methods' => ['POST']])]
    public function rembourser(AdminContext $context): RedirectResponse
    {
        return $this->transition($context, OrderTransition::Refund, 'Commande %s remboursée.');
    }

    /** @param AdminContext<Order> $context */
    private function transition(AdminContext $context, OrderTransition $transition, string $successMessage): RedirectResponse
    {
        $order = $context->getEntity()->getInstance();
        \assert($order instanceof Order);

        $token = (string) $context->getRequest()->query->get('_token', '');
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $token))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide : action annulée.');
            $this->audit->refus('transition', 'Order', $order->getId()->toRfc4122(), [
                'reference' => $order->getReference(),
                'transition' => $transition->value,
                'raison' => 'csrf_invalide',
            ]);
        } else {
            try {
                $this->adminTransitions->apply($order, $transition);
                $this->addFlash('success', \sprintf($successMessage, $order->getReference()));
            } catch (OrderTransitionException $e) {
                $this->audit->refus('transition', 'Order', $order->getId()->toRfc4122(), [
                    'reference' => $order->getReference(),
                    'transition' => $transition->value,
                    'raison' => $e->getMessage(),
                ]);
                $this->addFlash('danger', \sprintf('Action refusée pour la commande %s : %s', $order->getReference(), $e->getMessage()));
            }
        }

        return $this->redirect($this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($order->getId()->toRfc4122())
            ->generateUrl());
    }

    private function transitionUrl(string $action, Order $order): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction($action)
            ->setEntityId($order->getId()->toRfc4122())
            ->set('_token', $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue())
            ->generateUrl();
    }

    /** @return array<string, OrderStatus> libellé (français sous /admin) => statut */
    private function statusChoices(): array
    {
        $choices = [];
        foreach (OrderStatus::cases() as $status) {
            $choices[$status->trans($this->translator)] = $status;
        }

        return $choices;
    }
}
