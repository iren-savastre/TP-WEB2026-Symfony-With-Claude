<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    public function testSnapshotCopieNomImageEtPrix(): void
    {
        $product = (new Product())->setName('Clarinette Buffet R13')->setPriceInCents(250000)->setImageFilename('r13.jpg');

        $item = OrderItem::snapshot(new Order(), $product, 2);

        self::assertSame('Clarinette Buffet R13', $item->getProductName());
        self::assertSame('r13.jpg', $item->getProductImage());
        self::assertSame(250000, $item->getUnitPriceInCents());
        self::assertSame(500000, $item->getLineTotalInCents());
    }

    public function testSnapshotResteFigeApresModificationDuProduit(): void
    {
        $product = (new Product())->setName('Ancien nom')->setPriceInCents(1000);
        $item = OrderItem::snapshot(new Order(), $product, 1);

        $product->setName('Nouveau nom')->setPriceInCents(9999)->setImageFilename('nouvelle.jpg');

        self::assertSame('Ancien nom', $item->getProductName());
        self::assertSame(1000, $item->getUnitPriceInCents());
        self::assertNull($item->getProductImage());
    }

    public function testQuantiteHorsBornesRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OrderItem::snapshot(new Order(), (new Product())->setPriceInCents(100), 0);
    }

    public function testProprietesSontReadonly(): void
    {
        $item = OrderItem::snapshot(new Order(), (new Product())->setName('X')->setPriceInCents(100), 1);
        $propriete = new \ReflectionProperty(OrderItem::class, 'unitPriceInCents');

        self::assertTrue($propriete->isReadOnly());
        $this->expectException(\Error::class);
        $propriete->setValue($item, 1);
    }
}
