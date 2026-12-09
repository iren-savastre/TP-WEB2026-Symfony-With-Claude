<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Dto\Checkout\CheckoutData;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\CheckoutService;
use App\Service\Order\Exception\CartChangedException;
use App\Service\Order\Exception\EmptyCartException;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutServiceTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        self::getContainer()->get(RequestStack::class)->push($requete);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function service(): CheckoutService
    {
        return self::getContainer()->get(CheckoutService::class);
    }

    private function client(): User
    {
        return UserFactory::createOne(['email' => 'julien@example.com', 'firstName' => 'Julien', 'lastName' => 'Martin']);
    }

    /**
     * @param list<array{Product, int}> $lignes
     */
    private function remplirPanier(array $lignes): void
    {
        $panier = [];
        foreach ($lignes as [$produit, $quantite]) {
            $panier[$produit->getId()->toRfc4122()] = $quantite;
        }
        $this->session->set('cart', $panier);
    }

    private function donnees(int $total, string $pays = 'FR'): CheckoutData
    {
        $donnees = new CheckoutData();
        $donnees->fullName = 'Julien Martin';
        $donnees->street = '12 rue des Lilas';
        $donnees->streetComplement = 'Bâtiment B';
        $donnees->postalCode = '69003';
        $donnees->city = 'Lyon';
        $donnees->countryCode = $pays;
        $donnees->expectedTotalInCents = $total;

        return $donnees;
    }

    private function nombreDeCommandes(): int
    {
        return $this->em()->getRepository(Order::class)->count([]);
    }

    public function testLaLangueDeLaCommandeEstCelleTransmiseEtFrancaisParDefaut(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 2000, 'stock' => 5]);
        $this->remplirPanier([[$produit, 1]]);

        $neerlandaise = $this->service()->placeOrder($client, $this->donnees(2000), AppLocale::Nl);
        $this->remplirPanier([[$produit, 1]]);
        $francaise = $this->service()->placeOrder($client, $this->donnees(2000));

        $this->em()->clear();
        $repository = $this->em()->getRepository(Order::class);
        self::assertSame(AppLocale::Nl, $repository->find($neerlandaise->getId())->getLocale());
        self::assertSame(AppLocale::Fr, $repository->find($francaise->getId())->getLocale());
    }

    public function testLaCommandeEstCreeeEnAttenteDePaiementAvecUnSnapshotExact(): void
    {
        $client = $this->client();
        $clarinette = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 3, 'imageFilename' => 'r13.jpg']);
        $anches = $this->creerProduit(['name' => 'Boîte d\'anches', 'priceInCents' => 4999, 'stock' => 10]);
        $this->remplirPanier([[$clarinette, 1], [$anches, 3]]);

        $commande = $this->service()->placeOrder($client, $this->donnees(144897));

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertNotNull($relue, 'La commande doit être persistée.');
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertSame(144897, $relue->getTotalInCents(), 'Total en centimes entiers : 129900 + 3 x 4999.');
        self::assertSame('julien@example.com', $relue->getCustomerEmail());
        self::assertTrue($relue->getUser()->getId()->equals($client->getId()));
        self::assertCount(2, $relue->getItems());

        $lignes = $relue->getItems()->toArray();
        self::assertSame('Clarinette Buffet R13', $lignes[0]->getProductName());
        self::assertSame('r13.jpg', $lignes[0]->getProductImage());
        self::assertSame(129900, $lignes[0]->getUnitPriceInCents());
        self::assertSame(1, $lignes[0]->getQuantity());
        self::assertSame("Boîte d'anches", $lignes[1]->getProductName());
        self::assertNull($lignes[1]->getProductImage());
        self::assertSame(4999, $lignes[1]->getUnitPriceInCents());
        self::assertSame(14997, $lignes[1]->getLineTotalInCents());

        $adresse = $relue->getShippingAddress();
        self::assertNotNull($adresse);
        self::assertSame('Julien Martin', $adresse->getFullName());
        self::assertSame('12 rue des Lilas', $adresse->getStreet());
        self::assertSame('Bâtiment B', $adresse->getStreetComplement());
        self::assertSame('69003', $adresse->getPostalCode());
        self::assertSame('Lyon', $adresse->getCity());
        self::assertSame('FR', $adresse->getCountryCode());
    }

    public function testLeStockEstInchangeEtLePanierConserve(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $this->remplirPanier([[$produit, 2]]);

        $this->service()->placeOrder($client, $this->donnees(2000));

        $this->em()->clear();
        self::assertSame(5, $this->em()->find(Product::class, $produit->getId())->getStock(), 'Le stock n\'est décrémenté qu\'au paiement.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get('cart'), 'Le panier n\'est vidé qu\'après paiement.');
    }

    public function testUnPrixModifieApresLaCommandeNeChangeNiLeSnapshotNiLeTotal(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['name' => 'Piano droit', 'priceInCents' => 250000, 'stock' => 2]);
        $this->remplirPanier([[$produit, 1]]);
        $commande = $this->service()->placeOrder($client, $this->donnees(250000));
        $id = $commande->getId();

        $produit->setPriceInCents(300000)->setName('Piano droit (nouvelle édition)');
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $id);
        self::assertSame(250000, $relue->getTotalInCents());
        self::assertSame(250000, $relue->getItems()->first()->getUnitPriceInCents());
        self::assertSame('Piano droit', $relue->getItems()->first()->getProductName());
    }

    public function testUnPrixModifieEntreLAffichageEtLaSoumissionEstRefuse(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 10000, 'stock' => 5]);
        $this->remplirPanier([[$produit, 1]]);

        // Affichage du récapitulatif : le produit est chargé dans l'identity map avec l'ancien prix.
        $donnees = $this->service()->buildCheckoutData($client);
        self::assertSame(10000, $donnees->expectedTotalInCents);

        // Un autre processus modifie le prix en base entre l'affichage et la soumission.
        $this->em()->createQuery('UPDATE '.Product::class.' p SET p.priceInCents = 12000 WHERE p.id = :id')
            ->setParameter('id', $produit->getId(), 'uuid')
            ->execute();

        $donnees->fullName = 'Julien Martin';
        $donnees->street = '12 rue des Lilas';
        $donnees->postalCode = '69003';
        $donnees->city = 'Lyon';

        try {
            $this->service()->placeOrder($client, $donnees);
            self::fail('Le changement de prix aurait dû être détecté (HINT_REFRESH).');
        } catch (CartChangedException $e) {
            self::assertSame('flash.checkout.problem.total_changed', $e->getProblems()[0]['key']);
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
        self::assertTrue($this->em()->isOpen());
    }

    /**
     * @return iterable<string, array{callable(self, Product): void, string}>
     */
    public static function paniersInvalides(): iterable
    {
        yield 'produit désactivé' => [static function (self $t, Product $p): void {
            $p->setActive(false);
            $t->em()->flush();
        }, 'flash.checkout.problem.product_unavailable'];
        yield 'produit épuisé' => [static function (self $t, Product $p): void {
            $p->setStock(0);
            $t->em()->flush();
        }, 'flash.checkout.problem.product_unavailable'];
        yield 'produit supprimé' => [static function (self $t, Product $p): void {
            $t->em()->remove($p);
            $t->em()->flush();
        }, 'flash.checkout.problem.unavailable'];
        yield 'quantité supérieure au stock' => [static function (self $t, Product $p): void {
            $p->setStock(1);
            $t->em()->flush();
        }, 'flash.checkout.problem.limited_stock'];
    }

    /**
     * @param callable(self, Product): void $alterer
     */
    #[DataProvider('paniersInvalides')]
    public function testUnPanierDevenuInvalideEstRefuseSansCreerDeCommande(callable $alterer, string $messageAttendu): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $this->remplirPanier([[$produit, 2]]);
        $alterer($this, $produit);

        try {
            $this->service()->placeOrder($client, $this->donnees(2000));
            self::fail('Une CartChangedException était attendue.');
        } catch (CartChangedException $e) {
            self::assertSame($messageAttendu, $e->getProblems()[0]['key']);
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être persistée.');
        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager doit rester ouvert.');
    }

    public function testUneQuantiteSuperieureA99EnSessionEstRefusee(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 100, 'stock' => 500]);
        $this->remplirPanier([[$produit, 100]]);

        try {
            $this->service()->placeOrder($client, $this->donnees(10000));
            self::fail('Une CartChangedException était attendue.');
        } catch (CartChangedException $e) {
            self::assertSame('flash.checkout.problem.max_quantity', $e->getProblems()[0]['key']);
            self::assertSame(99, $e->getProblems()[0]['parameters']['count']);
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertTrue($this->em()->isOpen());
    }

    public function testUnTotalAttenduDifferentEstRefuse(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $this->remplirPanier([[$produit, 1]]);

        $this->expectException(CartChangedException::class);

        $this->service()->placeOrder($client, $this->donnees(999));
    }

    public function testUnPanierVideLeveEmptyCartException(): void
    {
        $client = $this->client();

        try {
            $this->service()->placeOrder($client, $this->donnees(0));
            self::fail('Une EmptyCartException était attendue.');
        } catch (EmptyCartException $e) {
            self::assertSame('flash.checkout.cart_empty', $e->getMessage());
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertTrue($this->em()->isOpen());
    }

    public function testLesAnciennesCommandesEnAttenteDuClientSontAnnuleesEtCellesDesAutresIntactes(): void
    {
        $client = $this->client();
        $autre = UserFactory::createOne();
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $adresse = OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon');
        $ancienne = OrderFactory::createOne(['user' => $client, 'status' => OrderStatus::PendingPayment, 'shippingAddress' => $adresse, 'lines' => [[$produit, 1]]]);
        $payee = OrderFactory::createOne(['user' => $client, 'status' => OrderStatus::Paid, 'shippingAddress' => $adresse, 'lines' => [[$produit, 1]]]);
        $dUnAutre = OrderFactory::createOne(['user' => $autre, 'status' => OrderStatus::PendingPayment, 'shippingAddress' => $adresse, 'lines' => [[$produit, 1]]]);
        $this->remplirPanier([[$produit, 1]]);

        $nouvelle = $this->service()->placeOrder($client, $this->donnees(1000));

        $this->em()->clear();
        self::assertSame(OrderStatus::Cancelled, $this->em()->find(Order::class, $ancienne->getId())->getStatus());
        self::assertSame(OrderStatus::Paid, $this->em()->find(Order::class, $payee->getId())->getStatus(), 'Une commande payée n\'est pas touchée.');
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $dUnAutre->getId())->getStatus(), 'La commande d\'un autre client reste intacte.');
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $nouvelle->getId())->getStatus());

        // ADR 0011 §2 : la commande remplacée (raison Superseded) ne déclenche pas d'e-mail « annulée ».
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        self::assertSame([], array_filter($transport->getSent(), static fn (Envelope $e): bool => $e->getMessage() instanceof SendEmailMessage), 'Aucun e-mail pour une commande remplacée par un nouveau checkout.');
    }

    public function testBuildCheckoutDataPreRemplitDepuisLaDerniereAdresse(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 2500, 'stock' => 5]);
        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::Shipped,
            'shippingAddress' => OrderFactory::address('Julien M.', '3 quai Perrache', '69002', 'Lyon', 'Étage 2', 'BE'),
            'lines' => [[$produit, 1]],
        ]);
        $this->remplirPanier([[$produit, 2]]);

        $donnees = $this->service()->buildCheckoutData($client);

        self::assertSame('Julien M.', $donnees->fullName);
        self::assertSame('Étage 2', $donnees->streetComplement);
        self::assertSame('BE', $donnees->countryCode);
        self::assertSame(5000, $donnees->expectedTotalInCents);
    }

    public function testBuildCheckoutDataSansHistoriqueUtiliseLeNomDuClient(): void
    {
        $client = $this->client();

        $donnees = $this->service()->buildCheckoutData($client);

        self::assertSame('Julien Martin', $donnees->fullName);
        self::assertSame('', $donnees->street);
        self::assertSame(0, $donnees->expectedTotalInCents);
    }
}
