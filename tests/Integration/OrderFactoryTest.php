<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * La factory rejoue le chemin du workflow par le marking store : statuts et dates doivent rester cohérents.
 */
final class OrderFactoryTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function creer(OrderStatus $statut): Order
    {
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => $statut,
            'createdAt' => new \DateTimeImmutable('2026-03-01 09:00:00'),
            'paidAt' => new \DateTimeImmutable('2026-03-01 09:30:00'),
            'shippedAt' => new \DateTimeImmutable('2026-03-02 14:00:00'),
            'shippingAddress' => OrderFactory::address('Client', '1 rue A', '75001', 'Paris'),
            'lines' => [[$this->creerProduit(['priceInCents' => 1999]), 3]],
        ]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(EntityManagerInterface::class)->find(Order::class, $commande->getId());
    }

    /**
     * @return iterable<string, array{OrderStatus, ?string, ?string}>
     */
    public static function statutsEtDates(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, null, null];
        yield 'pending_payment' => [OrderStatus::PendingPayment, null, null];
        yield 'paid' => [OrderStatus::Paid, '2026-03-01 09:30:00', null];
        yield 'shipped' => [OrderStatus::Shipped, '2026-03-01 09:30:00', '2026-03-02 14:00:00'];
        yield 'cancelled' => [OrderStatus::Cancelled, null, null];
        yield 'refunded' => [OrderStatus::Refunded, '2026-03-01 09:30:00', null];
    }

    #[DataProvider('statutsEtDates')]
    public function testLaFabriqueProduitChaqueStatutAvecDesDatesCoherentes(OrderStatus $statut, ?string $paidAt, ?string $shippedAt): void
    {
        $commande = $this->creer($statut);

        self::assertSame($statut, $commande->getStatus());
        self::assertSame($paidAt, $commande->getPaidAt()?->format('Y-m-d H:i:s'), 'paidAt pour '.$statut->value);
        self::assertSame($shippedAt, $commande->getShippedAt()?->format('Y-m-d H:i:s'), 'shippedAt pour '.$statut->value);
        self::assertSame('2026-03-01 09:00:00', $commande->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertSame(5997, $commande->getTotalInCents(), 'Total en centimes : 3 x 1999.');
    }

    public function testLeStatutParDefautEstCartSansDate(): void
    {
        $commande = OrderFactory::createOne();

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertNull($commande->getPaidAt());
        self::assertNull($commande->getShippedAt());
    }

    public function testLaStoryDeDemoNeContientAucuneCommandeCartEtDesDatesOrdonnees(): void
    {
        AppStory::load();

        $commandes = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findAll();
        self::assertNotEmpty($commandes);
        foreach ($commandes as $commande) {
            self::assertNotSame(OrderStatus::Cart, $commande->getStatus(), $commande->getReference());
            if (null !== $commande->getPaidAt()) {
                self::assertGreaterThanOrEqual($commande->getCreatedAt(), $commande->getPaidAt(), 'paidAt >= createdAt : '.$commande->getReference());
            }
            if (null !== $commande->getShippedAt()) {
                self::assertGreaterThanOrEqual($commande->getPaidAt(), $commande->getShippedAt(), 'shippedAt >= paidAt : '.$commande->getReference());
            }
        }
    }
}
