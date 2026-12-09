<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Enum\PaymentResult;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\Exception\InsufficientStockException;
use App\Service\Order\OrderPaymentService;
use App\Service\Order\OrderTransitions;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Paiement de bout en bout avec la base : transition « pay », stock, e-mail, rollback.
 */
final class OrderPaymentServiceTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function service(): OrderPaymentService
    {
        return self::getContainer()->get(OrderPaymentService::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @return list<Email>
     */
    private function emailsEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $emails = [];
        foreach ($transport->getSent() as $enveloppe) {
            $message = $enveloppe->getMessage();
            if ($message instanceof SendEmailMessage && $message->getMessage() instanceof Email) {
                $emails[] = $message->getMessage();
            }
        }

        return $emails;
    }

    /**
     * @param list<array{Product, int}> $lignes
     */
    private function commandeEnAttente(array $lignes, ?User $client = null, OrderStatus $statut = OrderStatus::PendingPayment, AppLocale $langue = AppLocale::Fr): Order
    {
        $client ??= UserFactory::createOne(['email' => 'julien@example.com', 'firstName' => 'Julien', 'lastName' => 'Martin']);

        return OrderFactory::createOne([
            'user' => $client,
            'status' => $statut,
            'locale' => $langue,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon', 'Bâtiment B', 'FR'),
            'lines' => $lignes,
        ]);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    public function testLaConfirmationPayeLaCommandeDecrementeLeStockEtPoseLaDate(): void
    {
        $clarinette = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 3]);
        $anches = $this->creerProduit(['name' => 'Boîte d\'anches', 'priceInCents' => 4999, 'stock' => 10]);
        $commande = $this->commandeEnAttente([[$clarinette, 1], [$anches, 3]]);

        $resultat = $this->service()->confirm($commande);

        self::assertSame(PaymentResult::Paid, $resultat);
        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertNotNull($relue->getPaidAt(), 'paidAt doit être posé.');
        self::assertSame(2, $this->stockEnBase($clarinette), 'Stock de la clarinette : 3 - 1.');
        self::assertSame(7, $this->stockEnBase($anches), 'Stock des anches : 10 - 3.');
    }

    public function testLaConfirmationMetEnFileUnEmailCompletAuClient(): void
    {
        $clarinette = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 3]);
        $anches = $this->creerProduit(['name' => 'Boîte d\'anches', 'priceInCents' => 4999, 'stock' => 10]);
        $commande = $this->commandeEnAttente([[$clarinette, 1], [$anches, 3]]);

        $this->service()->confirm($commande);

        $emails = $this->emailsEnFile();
        self::assertCount(1, $emails, 'Un seul e-mail de confirmation doit être en file.');
        $email = $emails[0];
        // Le rendu Twig n'a lieu qu'à la consommation du message : on le déclenche ici.
        (new BodyRenderer(self::getContainer()->get('twig')))->render($email);
        self::assertSame('julien@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('Confirmation de votre commande '.$commande->getReference(), $email->getSubject());

        $total = "1\u{202F}448,97\u{00A0}€";
        foreach (['html' => $email->getHtmlBody(), 'texte' => $email->getTextBody()] as $format => $corps) {
            self::assertIsString($corps, \sprintf('Le corps %s doit exister.', $format));
            self::assertStringContainsString($commande->getReference(), $corps, $format);
            self::assertStringContainsString('Clarinette Buffet R13', $corps, $format);
            self::assertStringContainsString('anches', $corps, $format);
            self::assertStringContainsString($total, $corps, 'Total formaté (129900 + 3 x 4999 centimes) : '.$format);
            self::assertStringContainsString('12 rue des Lilas', $corps, $format);
            self::assertStringContainsString('Bâtiment B', $corps, $format);
            self::assertStringContainsString('69003 Lyon', $corps, $format);
            self::assertStringContainsString('France', $corps, $format);
        }
    }

    /**
     * @return iterable<string, array{callable(self, Product): void}>
     */
    public static function ruptures(): iterable
    {
        yield 'stock insuffisant' => [static function (self $t, Product $p): void {
            $t->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$p->getId()->toBinary()]);
        }];
        yield 'produit désactivé' => [static function (self $t, Product $p): void {
            $t->connexion()->executeStatement('UPDATE product SET is_active = 0 WHERE id = ?', [$p->getId()->toBinary()]);
        }];
        yield 'produit supprimé' => [static function (self $t, Product $p): void {
            $t->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$p->getId()->toBinary()]);
        }];
    }

    /**
     * @param callable(self, Product): void $alterer
     */
    #[DataProvider('ruptures')]
    public function testUneRuptureAnnuleLaCommandeSansToucherAuStockEtEnvoieLEmailAnnuleeDansLaLangueDeLaCommande(callable $alterer): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $autre = $this->creerProduit(['priceInCents' => 500, 'stock' => 4]);
        $commande = $this->commandeEnAttente([[$produit, 2], [$autre, 1]], null, OrderStatus::PendingPayment, AppLocale::En);
        $id = $commande->getId();
        $alterer($this, $produit);
        $this->em()->clear();
        $commande = $this->em()->find(Order::class, $id);

        $resultat = $this->service()->confirm($commande);

        self::assertSame(PaymentResult::OutOfStock, $resultat);
        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager doit rester ouvert.');
        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(4, $this->stockEnBase($autre), 'Aucun stock ne doit être décrémenté, même pour les lignes disponibles.');
        self::assertNull($commande->getPaidAt());

        // ADR 0011 §2 : la rupture au paiement prévient le client (e-mail « annulée »), jamais de confirmation.
        $emails = $this->emailsEnFile();
        self::assertCount(1, $emails, 'Un seul e-mail (« annulée ») doit être en file.');
        $email = $emails[0];
        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertSame('en', $email->getLocale(), 'Langue de la commande.');
        self::assertSame('Cancellation of your order '.$commande->getReference(), $email->getSubject());
        self::assertSame('julien@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('emails/order_cancelled.html.twig', $email->getHtmlTemplate());
        self::assertSame('out_of_stock', $email->getContext()['reason'] ?? null, 'Raison « rupture de stock » transmise au gabarit.');
    }

    public function testUneRuptureLaisseLeStockDuProduitConcerneInchange(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commandeEnAttente([[$produit, 3]]);
        $this->connexion()->executeStatement('UPDATE product SET stock = 2 WHERE id = ?', [$produit->getId()->toBinary()]);

        $resultat = $this->service()->confirm($commande);

        self::assertSame(PaymentResult::OutOfStock, $resultat);
        self::assertSame(2, $this->stockEnBase($produit), 'Le stock insuffisant ne doit pas être modifié.');
    }

    public function testLEchecDuDecrementDeLaSecondeLigneAnnuleToutLeTraitement(): void
    {
        $premier = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $second = $this->creerProduit(['priceInCents' => 500, 'stock' => 4]);
        $commande = $this->commandeEnAttente([[$premier, 2], [$second, 3]]);

        // Un autre processus vide le second produit après la garde et avant son décrément : l'écouteur,
        // plus prioritaire que l'abonné applicatif, le simule dans la même transaction.
        $connexion = $this->connexion();
        $idSecond = $second->getId()->toBinary();
        self::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.pay',
            static function (CompletedEvent $e) use ($connexion, $idSecond): void {
                $connexion->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$idSecond]);
            },
            1000,
        );

        try {
            $this->service()->confirm($commande);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException $e) {
            self::assertStringContainsString('Stock insuffisant', $e->getMessage());
        }

        self::assertSame('pending_payment', $this->statutEnBase($commande), 'Le statut doit être restauré par le rollback.');
        self::assertSame(5, $this->stockEnBase($premier), 'Le décrément de la première ligne doit être annulé.');
        self::assertSame(4, $this->stockEnBase($second), 'La mise à zéro simulée est annulée avec la transaction.');
        self::assertNull($this->connexion()->fetchOne('SELECT paid_at FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]) ?: null, 'paidAt ne doit pas être persisté.');
        self::assertSame([], $this->emailsEnFile(), 'Aucun e-mail ne doit être envoyé.');
    }

    public function testUneCommandeDejaPayeeEstConfirmeeDeNouveauSansEffet(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commandeEnAttente([[$produit, 2]]);
        $this->service()->confirm($commande);

        $resultat = $this->service()->confirm($commande);

        self::assertSame(PaymentResult::AlreadyProcessed, $resultat, 'La confirmation est idempotente.');
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertSame(3, $this->stockEnBase($produit), 'Stock décrémenté une seule fois.');
        self::assertCount(1, $this->emailsEnFile());
    }

    public function testLAbandonAnnuleLaCommandeEnAttente(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commandeEnAttente([[$produit, 2]]);

        self::assertTrue($this->service()->abandon($commande));

        self::assertSame('cancelled', $this->statutEnBase($commande), 'L\'abandon doit être flushé en base.');
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame([], $this->emailsEnFile());
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonAbandonnables(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'annulée' => [OrderStatus::Cancelled];
        yield 'expédiée' => [OrderStatus::Shipped];
    }

    #[DataProvider('statutsNonAbandonnables')]
    public function testLAbandonHorsAttenteDePaiementNeModifieRien(OrderStatus $statut): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $commande = $this->commandeEnAttente([[$produit, 1]], null, $statut);

        self::assertFalse($this->service()->abandon($commande));
        self::assertSame($statut->value, $this->statutEnBase($commande));
    }

    public function testCheminCompletCheckoutPayShipParLeVraiWorkflow(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 2500, 'stock' => 4]);
        $client = UserFactory::createOne(['email' => 'julien@example.com']);
        $commande = OrderFactory::createOne([
            'user' => $client,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 2]],
        ]);
        $transitions = self::getContainer()->get(OrderTransitions::class);

        $transitions->apply($commande, OrderTransition::Checkout);
        $this->em()->flush();
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(4, $this->stockEnBase($produit), 'Le stock n\'est pas touché avant le paiement.');

        self::assertSame(PaymentResult::Paid, $this->service()->confirm($commande));
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertSame(2, $this->stockEnBase($produit));
        self::assertCount(1, $this->emailsEnFile());

        $transitions->apply($commande, OrderTransition::Ship);
        $this->em()->flush();
        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Shipped, $relue->getStatus());
        self::assertNotNull($relue->getPaidAt());
        self::assertNotNull($relue->getShippedAt());
    }
}
