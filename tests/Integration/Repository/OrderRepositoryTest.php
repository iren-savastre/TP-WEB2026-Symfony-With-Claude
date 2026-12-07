<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function repo(): OrderRepository
    {
        return self::getContainer()->get(OrderRepository::class);
    }

    /**
     * @param array<string, mixed> $attributs
     */
    private function commande(array $attributs): Order
    {
        $attributs += [
            'lines' => [[$this->creerProduit(['priceInCents' => 1000]), 1]],
            'shippingAddress' => OrderFactory::address('Client Test', '1 rue du Test', '75001', 'Paris'),
        ];

        return OrderFactory::createOne($attributs);
    }

    public function testFindForCustomerExclutLesPaniersEtLesCommandesDesAutres(): void
    {
        $client = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $this->commande(['user' => $client, 'status' => OrderStatus::Cart]);
        $payee = $this->commande(['user' => $client, 'status' => OrderStatus::Paid]);
        $this->commande(['user' => $autre, 'status' => OrderStatus::Paid]);

        $resultat = $this->repo()->findForCustomer($client);

        self::assertCount(1, $resultat, 'Ni le panier, ni la commande de l\'autre client.');
        self::assertTrue($payee->getId()->equals($resultat[0]->getId()));
    }

    public function testFindForCustomerTrieDeLaPlusRecenteALaPlusAncienne(): void
    {
        $client = UserFactory::createOne();
        $ancienne = $this->commande(['user' => $client, 'status' => OrderStatus::Shipped, 'createdAt' => new \DateTimeImmutable('2026-01-10 10:00:00')]);
        $recente = $this->commande(['user' => $client, 'status' => OrderStatus::PendingPayment, 'createdAt' => new \DateTimeImmutable('2026-03-10 10:00:00')]);
        $milieu = $this->commande(['user' => $client, 'status' => OrderStatus::Cancelled, 'createdAt' => new \DateTimeImmutable('2026-02-10 10:00:00')]);

        $resultat = $this->repo()->findForCustomer($client);

        self::assertSame(
            [$recente->getId()->toRfc4122(), $milieu->getId()->toRfc4122(), $ancienne->getId()->toRfc4122()],
            array_map(static fn (Order $o): string => $o->getId()->toRfc4122(), $resultat),
        );
    }

    public function testFindForCustomerChargeLesLignesParJointure(): void
    {
        $client = UserFactory::createOne();
        $a = $this->creerProduit(['priceInCents' => 500]);
        $b = $this->creerProduit(['priceInCents' => 700]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Paid, 'lines' => [[$a, 1], [$b, 2]]]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $resultat = $this->repo()->findForCustomer($client);

        self::assertCount(1, $resultat, 'Une commande n\'apparaît qu\'une fois malgré la jointure sur les lignes.');
        self::assertCount(2, $resultat[0]->getItems());
        self::assertSame(1900, $resultat[0]->getTotalInCents());
    }

    public function testFindForCustomerSansCommandeRetourneUneListeVide(): void
    {
        self::assertSame([], $this->repo()->findForCustomer(UserFactory::createOne()));
    }

    public function testFindLastShippingAddressForRetourneLAdresseDeLaDerniereCommande(): void
    {
        $client = UserFactory::createOne();
        $this->commande(['user' => $client, 'status' => OrderStatus::Shipped, 'createdAt' => new \DateTimeImmutable('2026-01-10'), 'shippingAddress' => OrderFactory::address('Ancien', '1 rue Ancienne', '75001', 'Paris')]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Paid, 'createdAt' => new \DateTimeImmutable('2026-03-10'), 'shippingAddress' => OrderFactory::address('Récent', '2 rue Récente', '4000', 'Liège', 'Étage 3', 'BE')]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $adresse = $this->repo()->findLastShippingAddressFor($client);

        self::assertNotNull($adresse);
        self::assertSame('Récent', $adresse->getFullName());
        self::assertSame('Étage 3', $adresse->getStreetComplement());
        self::assertSame('BE', $adresse->getCountryCode());
    }

    public function testFindLastShippingAddressForIgnoreLesCommandesSansAdresse(): void
    {
        $client = UserFactory::createOne();
        OrderFactory::createOne(['user' => $client, 'status' => OrderStatus::Cart, 'createdAt' => new \DateTimeImmutable('2026-05-01')]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Paid, 'createdAt' => new \DateTimeImmutable('2026-01-01'), 'shippingAddress' => OrderFactory::address('Avec Adresse', '1 rue A', '75001', 'Paris')]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $adresse = $this->repo()->findLastShippingAddressFor($client);

        self::assertSame('Avec Adresse', $adresse?->getFullName());
    }

    public function testFindLastShippingAddressForSansCommandeRetourneNull(): void
    {
        self::assertNull($this->repo()->findLastShippingAddressFor(UserFactory::createOne()));
    }

    public function testFindLastShippingAddressForNeRetournePasLAdresseDUnAutreClient(): void
    {
        $client = UserFactory::createOne();
        $this->commande(['user' => UserFactory::createOne(), 'status' => OrderStatus::Paid]);

        self::assertNull($this->repo()->findLastShippingAddressFor($client));
    }

    public function testFindPendingPaymentForUserNeRetourneQueLesCommandesEnAttenteDuClient(): void
    {
        $client = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $attente = $this->commande(['user' => $client, 'status' => OrderStatus::PendingPayment]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Paid]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Cancelled]);
        $this->commande(['user' => $client, 'status' => OrderStatus::Cart]);
        $this->commande(['user' => $autre, 'status' => OrderStatus::PendingPayment]);

        $resultat = $this->repo()->findPendingPaymentForUser($client);

        self::assertCount(1, $resultat);
        self::assertTrue($attente->getId()->equals($resultat[0]->getId()));
    }
}
