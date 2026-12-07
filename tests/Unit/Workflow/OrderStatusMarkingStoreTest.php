<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;

final class OrderStatusMarkingStoreTest extends TestCase
{
    public function testGetMarkingRetourneLaPlaceDuStatutCourant(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());

        $marking = $store->getMarking(new Order());

        self::assertSame(['cart' => 1], $marking->getPlaces());
    }

    public function testGetMarkingRefuseUnSujetQuiNEstPasUneCommande(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());

        $this->expectException(\InvalidArgumentException::class);

        $store->getMarking(new \stdClass());
    }

    public function testSetMarkingRefuseUnSujetQuiNEstPasUneCommande(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());

        $this->expectException(\InvalidArgumentException::class);

        $store->setMarking(new \stdClass(), new Marking(['paid' => 1]));
    }

    public function testSetMarkingRefuseUnMarkingSansPlace(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());

        $this->expectException(\LogicException::class);

        $store->setMarking(new Order(), new Marking([]));
    }

    public function testSetMarkingRefuseUnMarkingADeuxPlaces(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());

        $this->expectException(\LogicException::class);

        $store->setMarking(new Order(), new Marking(['paid' => 1, 'shipped' => 1]));
    }

    public function testSetMarkingEcritLeStatut(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());
        $commande = new Order();

        $store->setMarking($commande, new Marking(['pending_payment' => 1]));

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertNull($commande->getPaidAt(), 'Aucune date de paiement avant le paiement.');
        self::assertNull($commande->getShippedAt());
    }

    public function testPaidAtEstPoseAvecLHorlogeEtUneSeuleFois(): void
    {
        $horloge = new MockClock('2026-03-10 10:00:00');
        $store = new OrderStatusMarkingStore($horloge);
        $commande = new Order();

        $store->setMarking($commande, new Marking(['paid' => 1]));
        $premiere = $commande->getPaidAt();
        $horloge->modify('+2 days');
        $store->setMarking($commande, new Marking(['paid' => 1]));

        self::assertSame('2026-03-10 10:00:00', $premiere?->format('Y-m-d H:i:s'));
        self::assertEquals($premiere, $commande->getPaidAt(), 'paidAt ne doit être posé qu\'une seule fois.');
    }

    public function testShippedAtEstPoseAvecLHorlogeEtUneSeuleFois(): void
    {
        $horloge = new MockClock('2026-03-12 08:30:00');
        $store = new OrderStatusMarkingStore($horloge);
        $commande = new Order();

        $store->setMarking($commande, new Marking(['shipped' => 1]));
        $horloge->modify('+1 day');
        $store->setMarking($commande, new Marking(['shipped' => 1]));

        self::assertSame('2026-03-12 08:30:00', $commande->getShippedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($commande->getPaidAt(), 'Passer à shipped ne pose pas paidAt.');
    }

    public function testLesAutresStatutsNePosentAucuneDate(): void
    {
        $store = new OrderStatusMarkingStore(new MockClock());
        $commande = new Order();

        $store->setMarking($commande, new Marking(['cancelled' => 1]));

        self::assertNull($commande->getPaidAt());
        self::assertNull($commande->getShippedAt());
    }
}
