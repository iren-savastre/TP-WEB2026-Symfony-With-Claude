<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Uid\UuidV7;

final class OrderTest extends TestCase
{
    public function testEtatInitial(): void
    {
        $order = new Order();

        self::assertInstanceOf(UuidV7::class, $order->getId());
        self::assertSame(OrderStatus::Cart, $order->getStatus());
        self::assertSame(0, $order->getTotalInCents());
        self::assertMatchesRegularExpression('/^CMD-[0-9A-HJKMNP-TV-Z]{8}$/', $order->getReference());
    }

    public function testLaLangueParDefautEstLeFrancais(): void
    {
        self::assertSame(AppLocale::Fr, (new Order())->getLocale());
    }

    public function testLaLangueEstCelleDuConstructeurSansSetter(): void
    {
        self::assertSame(AppLocale::Nl, (new Order(AppLocale::Nl))->getLocale());
        self::assertSame(AppLocale::En, (new Order(locale: AppLocale::En))->getLocale());
        self::assertFalse(method_exists(Order::class, 'setLocale'));
    }

    public function testAucunSetStatusPublic(): void
    {
        self::assertFalse(method_exists(Order::class, 'setStatus'));
    }

    public function testAddItemMaintientLeTotal(): void
    {
        $order = new Order();
        $order->addItem((new Product())->setName('A')->setPriceInCents(1999), 2);
        $order->addItem((new Product())->setName('B')->setPriceInCents(500), 1);

        self::assertCount(2, $order->getItems());
        self::assertSame(4498, $order->getTotalInCents());
    }

    public function testAddItemRefuseHorsStatutPanier(): void
    {
        $order = new Order();
        // Passage au statut « pending_payment » par le seul écrivain autorisé : le marking store.
        (new OrderStatusMarkingStore(new MockClock()))->setMarking($order, new Marking([OrderStatus::PendingPayment->value => 1]));

        $this->expectException(\LogicException::class);
        $order->addItem((new Product())->setPriceInCents(100), 1);
    }

    public function testReferencesDifferentes(): void
    {
        self::assertNotSame((new Order())->getReference(), (new Order())->getReference());
    }
}
