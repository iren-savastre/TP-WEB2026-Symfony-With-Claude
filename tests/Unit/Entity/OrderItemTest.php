<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\AppLocale;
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

    /** ADR 0013 § 6 : le nom est copié dans la langue de la commande. */
    public function testSnapshotCopieLeNomDansLaLangueDeLaCommande(): void
    {
        $product = (new Product())->setName('Nai de concert')->setPriceInCents(1000)
            ->setTranslations(['ro' => ['name' => 'Nai de concert (ro)'], 'en' => ['name' => 'Concert nai']]);

        self::assertSame('Nai de concert (ro)', OrderItem::snapshot(new Order(AppLocale::Ro), $product, 1)->getProductName());
        self::assertSame('Concert nai', OrderItem::snapshot(new Order(AppLocale::En), $product, 1)->getProductName());
        self::assertSame('Nai de concert', OrderItem::snapshot(new Order(AppLocale::Fr), $product, 1)->getProductName(), 'Commande fr : nom français.');
    }

    public function testSnapshotRoSansTraductionCopieLeNomFrancais(): void
    {
        $product = (new Product())->setName('Nai de concert')->setPriceInCents(1000)->setTranslations(['en' => ['name' => 'Concert nai']]);

        self::assertSame('Nai de concert', OrderItem::snapshot(new Order(AppLocale::Ro), $product, 1)->getProductName());
    }

    public function testSnapshotTraduitResteFigeApresModificationDeLaTraduction(): void
    {
        $product = (new Product())->setName('Nai')->setPriceInCents(1000)->setTranslations(['ro' => ['name' => 'Nai vechi']]);
        $item = OrderItem::snapshot(new Order(AppLocale::Ro), $product, 1);

        $product->setTranslations(['ro' => ['name' => 'Nai nou']]);

        self::assertSame('Nai vechi', $item->getProductName());
    }
}
