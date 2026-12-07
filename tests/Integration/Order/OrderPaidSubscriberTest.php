<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Enum\PaymentResult;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\Exception\InsufficientStockException;
use App\Service\Order\OrderPaymentService;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Effets de « completed.pay » : stock décrémenté (bornes, lignes multiples) et e-mail exactement une fois.
 */
final class OrderPaidSubscriberTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @param list<array{Product, int}> $lignes
     */
    private function commande(array $lignes): Order
    {
        return OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com']),
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => $lignes,
        ]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function nombreEmails(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        return \count(array_filter(
            $transport->getSent(),
            static fn ($e): bool => $e->getMessage() instanceof SendEmailMessage,
        ));
    }

    public function testAcheterToutLeStockLeRamenerExactementAZero(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 129900, 'stock' => 2]);
        $commande = $this->commande([[$produit, 2]]);

        self::assertSame(PaymentResult::Paid, self::getContainer()->get(OrderPaymentService::class)->confirm($commande));

        self::assertSame(0, $this->stock($produit), 'Stock égal à la quantité : il tombe à zéro, sans passer sous zéro.');
        self::assertSame(0, $produit->getStock(), 'L\'entité en mémoire est rafraîchie.');
    }

    public function testLeMemeProduitSurDeuxLignesEstDecrementeDeLaSommeDesQuantites(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 10]);
        $commande = $this->commande([[$produit, 3], [$produit, 4]]);

        self::assertSame(PaymentResult::Paid, self::getContainer()->get(OrderPaymentService::class)->confirm($commande));

        self::assertSame(3, $this->stock($produit));
    }

    public function testLeMemeProduitSurDeuxLignesAuDelaDuStockLeveUneExceptionEtAnnuleTout(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 6]);
        $commande = $this->commande([[$produit, 3], [$produit, 4]]);

        // LIMITE CONNUE : la garde 'pay' compare chaque ligne au stock (3 <= 6, 4 <= 6) sans les cumuler ; seul le
        // décrément atomique de l'abonné détecte la rupture (InsufficientStockException, donc 500 au lieu de
        // OutOfStock). Inatteignable via CheckoutService (le panier a une ligne par produit), mais à signaler.
        try {
            self::getContainer()->get(OrderPaymentService::class)->confirm($commande);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException) {
        }

        self::assertSame(6, $this->stock($produit), 'Aucun décrément partiel ne doit subsister (rollback).');
        self::assertSame('pending_payment', (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]));
        self::assertSame(0, $this->nombreEmails());
    }

    public function testLEmailEstEnvoyeExactementUneFoisMemeSiLaConfirmationEstRejouee(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 10]);
        $commande = $this->commande([[$produit, 2]]);
        $service = self::getContainer()->get(OrderPaymentService::class);

        $service->confirm($commande);
        $service->confirm($commande);
        $service->confirm($commande);

        self::assertSame(1, $this->nombreEmails(), 'Une seule confirmation par e-mail.');
        self::assertSame(8, $this->stock($produit), 'Le stock n\'est décrémenté qu\'une fois.');
    }

    public function testAucunEmailNiDecrementPourUnPaiementAbandonne(): void
    {
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 10]);
        $commande = $this->commande([[$produit, 2]]);

        self::assertTrue(self::getContainer()->get(OrderPaymentService::class)->abandon($commande));

        self::assertSame(0, $this->nombreEmails());
        self::assertSame(10, $this->stock($produit));
    }
}
