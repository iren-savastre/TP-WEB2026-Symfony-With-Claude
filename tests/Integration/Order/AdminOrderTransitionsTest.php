<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\AdminOrderTransitions;
use App\Service\Order\Exception\OrderTransitionException;
use App\Service\Order\OrderPaymentService;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Transitions déclenchées par le back-office : périmètre autorisé, refus, relecture sous verrou, stock.
 */
final class AdminOrderTransitionsTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function service(): AdminOrderTransitions
    {
        return self::getContainer()->get(AdminOrderTransitions::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function commande(OrderStatus $statut, ?Product $produit = null, int $quantite = 2): Order
    {
        $produit ??= $this->creerProduit(['priceInCents' => 2500, 'stock' => 5]);

        return OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, $quantite]],
        ]);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    public function testSeulesExpedierAnnulerEtRembourserSontAutorisees(): void
    {
        foreach ([OrderTransition::Ship, OrderTransition::Cancel, OrderTransition::Refund] as $transition) {
            self::assertTrue($this->service()->isAllowed($transition), $transition->value);
        }
        foreach ([OrderTransition::Pay, OrderTransition::Checkout] as $transition) {
            self::assertFalse($this->service()->isAllowed($transition), $transition->value.' est réservée à la passerelle / au client.');
        }
    }

    /**
     * @return iterable<string, array{OrderStatus, OrderTransition, bool}>
     */
    public static function possibilites(): iterable
    {
        yield 'ship depuis paid' => [OrderStatus::Paid, OrderTransition::Ship, true];
        yield 'refund depuis paid' => [OrderStatus::Paid, OrderTransition::Refund, true];
        yield 'refund depuis shipped' => [OrderStatus::Shipped, OrderTransition::Refund, true];
        yield 'cancel depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Cancel, true];
        yield 'ship depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Ship, false];
        yield 'cancel depuis paid' => [OrderStatus::Paid, OrderTransition::Cancel, false];
        yield 'ship depuis shipped' => [OrderStatus::Shipped, OrderTransition::Ship, false];
        yield 'pay depuis pending_payment (réservée)' => [OrderStatus::PendingPayment, OrderTransition::Pay, false];
        yield 'ship depuis cancelled' => [OrderStatus::Cancelled, OrderTransition::Ship, false];
        yield 'refund depuis refunded' => [OrderStatus::Refunded, OrderTransition::Refund, false];
    }

    #[DataProvider('possibilites')]
    public function testCanApplyCombineLePerimetreAdminEtLeWorkflow(OrderStatus $statut, OrderTransition $transition, bool $attendu): void
    {
        self::assertSame($attendu, $this->service()->canApply($this->commande($statut), $transition));
    }

    public function testExpedierUneCommandePayeePoseLaDateEtPersiste(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        $this->service()->apply($commande, OrderTransition::Ship);

        self::assertSame('shipped', $this->statutEnBase($commande));
        self::assertNotNull($this->connexion()->fetchOne('SELECT shipped_at FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]));
    }

    public function testPayEtCheckoutSontRefuseesSansToucherALaCommande(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);

        foreach ([OrderTransition::Pay, OrderTransition::Checkout] as $transition) {
            try {
                $this->service()->apply($commande, $transition);
                self::fail('La transition '.$transition->value.' aurait dû être refusée.');
            } catch (OrderTransitionException $e) {
                self::assertStringContainsString($transition->value, $e->getMessage());
            }
        }

        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertTrue($this->em()->isOpen());
    }

    public function testUneTransitionImpossibleLeveUneExceptionSansFermerLEntityManager(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);

        try {
            $this->service()->apply($commande, OrderTransition::Ship);
            self::fail('Expédier une commande non payée aurait dû être refusé.');
        } catch (OrderTransitionException) {
        }

        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager doit rester ouvert après un refus.');
        self::assertSame('pending_payment', $this->statutEnBase($commande));
    }

    public function testUnStatutPerimeEnMemoireNEcraseJamaisUnPaiementConcurrent(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        // Le client vient de payer dans un autre processus : en mémoire, la commande est encore en attente.
        $this->connexion()->executeStatement("UPDATE customer_order SET status = 'paid', paid_at = NOW() WHERE id = ?", [$commande->getId()->toBinary()]);

        try {
            $this->service()->apply($commande, OrderTransition::Cancel);
            self::fail('L\'annulation d\'une commande payée aurait dû être refusée.');
        } catch (OrderTransitionException) {
        }

        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertTrue($this->em()->isOpen());
    }

    public function testLeRemboursementNeRemetPasLeStockEnVente(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 2500, 'stock' => 5]);
        $commande = $this->commande(OrderStatus::PendingPayment, $produit, 2);
        self::getContainer()->get(OrderPaymentService::class)->confirm($commande);
        self::assertSame(3, (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]));

        $this->service()->apply($commande, OrderTransition::Refund);

        self::assertSame('refunded', $this->statutEnBase($commande));
        self::assertSame(3, (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]), 'ADR 0006 : pas de remise en stock au remboursement.');
    }

    public function testLAnnulationNeToucheJamaisAuStock(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 2500, 'stock' => 5]);
        $commande = $this->commande(OrderStatus::PendingPayment, $produit, 2);

        $this->service()->apply($commande, OrderTransition::Cancel);

        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(5, (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]));
    }

    public function testLeStatutCibleCorrespondALaTransition(): void
    {
        self::assertSame(OrderStatus::Shipped, AdminOrderTransitions::targetStatus(OrderTransition::Ship));
        self::assertSame(OrderStatus::Cancelled, AdminOrderTransitions::targetStatus(OrderTransition::Cancel));
        self::assertSame(OrderStatus::Refunded, AdminOrderTransitions::targetStatus(OrderTransition::Refund));
        self::assertNull(AdminOrderTransitions::targetStatus(OrderTransition::Pay));
        self::assertNull(AdminOrderTransitions::targetStatus(OrderTransition::Checkout));
    }
}
