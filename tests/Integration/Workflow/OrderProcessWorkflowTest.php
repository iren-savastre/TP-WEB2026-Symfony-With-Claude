<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Service\Order\Exception\OrderTransitionException;
use App\Service\Order\OrderTransitions;
use App\Workflow\OrderStatusMarkingStore;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Noyau du workflow « order_process » (sans base de données) : structure, chemins valides et refus.
 */
final class OrderProcessWorkflowTest extends KernelTestCase
{
    private OrderTransitions $transitions;
    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->transitions = self::getContainer()->get(OrderTransitions::class);
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    private function commandeAuStatut(OrderStatus $statut): Order
    {
        $produit = (new Product())->setName('Clarinette Buffet')->setPriceInCents(129900)->setStock(5)->setActive(true);
        $commande = (new Order())
            ->setUser((new User())->setEmail('client@example.com'))
            ->setCustomerEmail('client@example.com')
            ->setShippingAddress(new ShippingAddress('Julien Martin', '12 rue des Lilas', null, '69003', 'Lyon', 'FR'));
        $commande->addItem($produit, 1);

        $chemins = [
            OrderStatus::Cart->value => [],
            OrderStatus::PendingPayment->value => ['pending_payment'],
            OrderStatus::Paid->value => ['pending_payment', 'paid'],
            OrderStatus::Shipped->value => ['pending_payment', 'paid', 'shipped'],
            OrderStatus::Cancelled->value => ['pending_payment', 'cancelled'],
            OrderStatus::Refunded->value => ['pending_payment', 'paid', 'refunded'],
        ];
        $store = new OrderStatusMarkingStore(new MockClock());
        foreach ($chemins[$statut->value] as $place) {
            $store->setMarking($commande, new Marking([$place => 1]));
        }

        return $commande;
    }

    public function testLesPlacesCorrespondentAuxCasDeLEnumOrderStatus(): void
    {
        $places = array_keys($this->workflow->getDefinition()->getPlaces());

        self::assertEqualsCanonicalizing(array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()), $places);
    }

    public function testLaPlaceInitialEstCart(): void
    {
        self::assertSame(['cart'], $this->workflow->getDefinition()->getInitialPlaces());
    }

    public function testLesTransitionsCorrespondentExactementAuxCasDeLEnumOrderTransition(): void
    {
        $attendues = [
            'checkout' => [['cart'], ['pending_payment']],
            'pay' => [['pending_payment'], ['paid']],
            'ship' => [['paid'], ['shipped']],
            'cancel' => [['cart', 'pending_payment'], ['cancelled']],
            'refund' => [['paid', 'shipped'], ['refunded']],
        ];

        // Une state_machine éclate une transition à plusieurs origines en plusieurs objets de même nom.
        $reelles = [];
        foreach ($this->workflow->getDefinition()->getTransitions() as $transition) {
            $nom = $transition->getName();
            $reelles[$nom] ??= [[], []];
            $reelles[$nom][0] = array_values(array_unique([...$reelles[$nom][0], ...$transition->getFroms()]));
            $reelles[$nom][1] = array_values(array_unique([...$reelles[$nom][1], ...$transition->getTos()]));
        }
        ksort($attendues);
        ksort($reelles);

        self::assertSame($attendues, $reelles, 'Les transitions du workflow doivent être exactement celles attendues.');
        self::assertEqualsCanonicalizing(
            array_map(static fn (OrderTransition $t): string => $t->value, OrderTransition::cases()),
            array_keys($reelles),
            "L'enum OrderTransition doit rester synchrone avec workflow.yaml.",
        );
    }

    public function testChaqueTransitionPorteUnLibelleFrancais(): void
    {
        $metadata = $this->workflow->getMetadataStore();

        foreach ($this->workflow->getDefinition()->getTransitions() as $transition) {
            self::assertNotEmpty($metadata->getMetadata('label', $transition), 'Libellé manquant : '.$transition->getName());
        }
    }

    public function testCheminNominalCheckoutPuisPayPuisShip(): void
    {
        $commande = $this->commandeAuStatut(OrderStatus::Cart);

        $this->transitions->apply($commande, OrderTransition::Checkout);
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());

        // La transition « pay » déclenche l'abonné (stock en base, e-mail) : elle est testée avec la base
        // (paiement de bout en bout). Ici, la commande est portée à « paid » par le marking store seul.
        $commande = $this->commandeAuStatut(OrderStatus::Paid);
        self::assertNotNull($commande->getPaidAt(), 'paidAt est posé par le marking store.');

        $this->transitions->apply($commande, OrderTransition::Ship);
        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
        self::assertNotNull($commande->getShippedAt());
    }

    public function testAnnulationDepuisLePanierEtDepuisLAttenteDePaiement(): void
    {
        $panier = $this->commandeAuStatut(OrderStatus::Cart);
        $this->transitions->apply($panier, OrderTransition::Cancel);
        self::assertSame(OrderStatus::Cancelled, $panier->getStatus());

        $attente = $this->commandeAuStatut(OrderStatus::PendingPayment);
        $this->transitions->apply($attente, OrderTransition::Cancel);
        self::assertSame(OrderStatus::Cancelled, $attente->getStatus());
    }

    public function testRemboursementDepuisPayeeEtDepuisExpediee(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped] as $statut) {
            $commande = $this->commandeAuStatut($statut);

            $this->transitions->apply($commande, OrderTransition::Refund);

            self::assertSame(OrderStatus::Refunded, $commande->getStatus(), 'Remboursement depuis '.$statut->value);
        }
    }

    /**
     * @return iterable<string, array{OrderStatus, OrderTransition}>
     */
    public static function transitionsRefusees(): iterable
    {
        yield 'pay depuis cart' => [OrderStatus::Cart, OrderTransition::Pay];
        yield 'ship depuis cart' => [OrderStatus::Cart, OrderTransition::Ship];
        yield 'refund depuis cart' => [OrderStatus::Cart, OrderTransition::Refund];
        yield 'checkout depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Checkout];
        yield 'ship depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Ship];
        yield 'refund depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Refund];
        yield 'checkout depuis paid' => [OrderStatus::Paid, OrderTransition::Checkout];
        yield 'pay depuis paid' => [OrderStatus::Paid, OrderTransition::Pay];
        yield 'cancel depuis paid' => [OrderStatus::Paid, OrderTransition::Cancel];
        yield 'cancel depuis shipped' => [OrderStatus::Shipped, OrderTransition::Cancel];
        yield 'ship depuis shipped' => [OrderStatus::Shipped, OrderTransition::Ship];
        yield 'pay depuis shipped' => [OrderStatus::Shipped, OrderTransition::Pay];
        foreach ([OrderStatus::Cancelled, OrderStatus::Refunded] as $final) {
            foreach (OrderTransition::cases() as $transition) {
                yield \sprintf('%s depuis %s', $transition->value, $final->value) => [$final, $transition];
            }
        }
    }

    #[DataProvider('transitionsRefusees')]
    public function testTransitionRefuseeLeveUneOrderTransitionException(OrderStatus $depart, OrderTransition $transition): void
    {
        $commande = $this->commandeAuStatut($depart);

        self::assertFalse($this->transitions->can($commande, $transition));
        try {
            $this->transitions->apply($commande, $transition);
            self::fail('La transition aurait dû être refusée.');
        } catch (OrderTransitionException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertSame($depart, $commande->getStatus(), 'Le statut est inchangé après un refus.');
        }
    }

    public function testLeMessageDUneTransitionRefuseeParLeMarquageEstEnFrancais(): void
    {
        $commande = $this->commandeAuStatut(OrderStatus::Cancelled);

        try {
            $this->transitions->apply($commande, OrderTransition::Pay);
            self::fail('La transition aurait dû être refusée.');
        } catch (OrderTransitionException $e) {
            // Non-régression : le blocage « marquage » anglais de Symfony ne doit pas fuiter.
            self::assertStringNotContainsString('The marking does not enable the transition', $e->getMessage());
            self::assertSame([], $e->getReasons());
            self::assertStringContainsString('« pay »', $e->getMessage());
            self::assertStringContainsString('Annulée', $e->getMessage());
        }
    }

    public function testRefusParUneGardeExposeLesRaisons(): void
    {
        $commande = (new Order())->setCustomerEmail('');

        try {
            $this->transitions->apply($commande, OrderTransition::Checkout);
            self::fail('Le checkout d\'une commande vide aurait dû être refusé.');
        } catch (OrderTransitionException $e) {
            self::assertContains('La commande ne contient aucun article.', $e->getReasons());
            self::assertContains('Une adresse de livraison est obligatoire.', $e->getReasons());
            self::assertContains('La commande doit être rattachée à un client.', $e->getReasons());
            self::assertContains("L'adresse e-mail du client est obligatoire.", $e->getReasons());
            self::assertStringContainsString('La commande ne contient aucun article.', $e->getMessage());
            self::assertSame(OrderStatus::Cart, $commande->getStatus());
        }
    }

    public function testPayEstRefuseSiLeStockEstInsuffisantAvecLaRaison(): void
    {
        $commande = $this->commandeAuStatut(OrderStatus::PendingPayment);
        $commande->getItems()->first()->getProduct()->setStock(0);

        try {
            $this->transitions->apply($commande, OrderTransition::Pay);
            self::fail('Le paiement aurait dû être refusé.');
        } catch (OrderTransitionException $e) {
            self::assertSame(["« Clarinette Buffet » n'est plus disponible en quantité suffisante."], $e->getReasons());
            self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        }
    }

    public function testApplyNeFaitAucunFlush(): void
    {
        $reel = self::getContainer()->get(EntityManagerInterface::class);
        $commande = $this->commandeAuStatut(OrderStatus::Cart);

        $this->transitions->apply($commande, OrderTransition::Checkout);

        self::assertFalse($reel->contains($commande), 'apply() ne persiste pas la commande.');
        self::assertSame(0, $reel->getUnitOfWork()->size(), 'apply() ne planifie rien dans l\'unité de travail.');
    }
}
