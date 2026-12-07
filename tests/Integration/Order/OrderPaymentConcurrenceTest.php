<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Enum\PaymentResult;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\OrderPaymentService;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Bundle\FrameworkBundle\Test\TestContainer;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Séquences entrelacées de deux « requêtes » (deux noyaux, donc deux EntityManager et deux connexions),
 * reprises de la démonstration de l'audit : B charge la commande, A paie et valide, puis B confirme
 * avec son entité périmée. Avant correctif : stock décrémenté deux fois, deux e-mails, ou « paid → cancelled ».
 */
final class OrderPaymentConcurrenceTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private ?KernelInterface $noyauB = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->noyauB = self::createKernel();
        $this->noyauB->boot();
    }

    protected function tearDown(): void
    {
        $this->noyauB?->shutdown();
        $this->noyauB = null;
        parent::tearDown();
    }

    private function conteneurB(): TestContainer
    {
        return $this->noyauB->getContainer()->get('test.service_container');
    }

    private function emB(): EntityManagerInterface
    {
        return $this->conteneurB()->get(EntityManagerInterface::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /** Nombre d'e-mails mis en file dans un conteneur donné. */
    private function emails(Container $conteneur): int
    {
        $transport = $conteneur->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        return \count(array_filter($transport->getSent(), static fn ($e): bool => $e->getMessage() instanceof SendEmailMessage));
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function statut(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function commande(Product $produit, int $quantite): Order
    {
        return OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com']),
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, $quantite]],
        ]);
    }

    public function testDeuxConfirmationsEntrelaceesNeDecremententLeStockQuUneFois(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commande($produit, 1);
        $obsolete = $this->emB()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::PendingPayment, $obsolete->getStatus());

        $a = self::getContainer()->get(OrderPaymentService::class)->confirm($commande);
        $b = $this->conteneurB()->get(OrderPaymentService::class)->confirm($obsolete);

        self::assertSame(PaymentResult::Paid, $a);
        self::assertSame(PaymentResult::AlreadyProcessed, $b);
        self::assertSame(4, $this->stock($produit), 'Stock décrémenté une seule fois.');
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(1, $this->emails(self::getContainer()));
        self::assertSame(0, $this->emails($this->conteneurB()), 'Aucun second e-mail.');
    }

    public function testUneConfirmationPerimeeNeTransformeJamaisUneCommandePayeeEnAnnulee(): void
    {
        // Quantité = stock : après A, la garde « pay » de B serait fausse et lui ferait appliquer « cancel ».
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 2]);
        $commande = $this->commande($produit, 2);
        $obsolete = $this->emB()->find(Order::class, $commande->getId());

        $a = self::getContainer()->get(OrderPaymentService::class)->confirm($commande);
        $b = $this->conteneurB()->get(OrderPaymentService::class)->confirm($obsolete);

        self::assertSame(PaymentResult::Paid, $a);
        self::assertSame(PaymentResult::AlreadyProcessed, $b);
        self::assertSame('paid', $this->statut($commande), 'Jamais paid → cancelled.');
        self::assertSame(0, $this->stock($produit));
        self::assertNotNull($this->connexion()->fetchOne('SELECT paid_at FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]));
    }

    public function testUnAbandonPerimeNAnnulePasUneCommandeDejaPayee(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commande($produit, 1);
        $obsolete = $this->emB()->find(Order::class, $commande->getId());

        self::getContainer()->get(OrderPaymentService::class)->confirm($commande);
        $abandonne = $this->conteneurB()->get(OrderPaymentService::class)->abandon($obsolete);

        self::assertFalse($abandonne);
        self::assertSame('paid', $this->statut($commande));
    }
}
