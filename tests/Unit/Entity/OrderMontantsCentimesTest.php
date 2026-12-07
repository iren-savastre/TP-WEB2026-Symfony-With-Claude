<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Montants de commande en centimes entiers : aucun flottant, aucun arrondi.
 */
final class OrderMontantsCentimesTest extends TestCase
{
    private function produit(int $prix): Product
    {
        return (new Product())->setName('Produit')->setPriceInCents($prix)->setStock(500);
    }

    public function testLeTotalEstUnEntierExactSurDesPrixSansPartieDecimaleBinaire(): void
    {
        // 3 x 19,99 € et 7 x 0,10 € : des flottants donneraient 59.97 / 0.7000000000000001.
        $commande = new Order();
        $commande->addItem($this->produit(1999), 3);
        $commande->addItem($this->produit(10), 7);

        self::assertIsInt($commande->getTotalInCents());
        self::assertSame(5997 + 70, $commande->getTotalInCents(), 'Total exact en centimes.');
    }

    public function testLeTotalEstLaSommeDesTotauxDeLigne(): void
    {
        $commande = new Order();
        $commande->addItem($this->produit(129900), 2);
        $commande->addItem($this->produit(4999), 99);
        $commande->addItem($this->produit(1), 1);

        $somme = array_sum(array_map(static fn (OrderItem $i): int => $i->getLineTotalInCents(), $commande->getItems()->toArray()));

        self::assertSame($somme, $commande->getTotalInCents());
        self::assertSame(259800 + 494901 + 1, $commande->getTotalInCents());
    }

    public function testUnGrosMontantResteUnEntierSansDepassement(): void
    {
        // 99 pianos à 250 000,00 € : 2 475 000 000 centimes, supérieur à 2^31 mais exact en int 64 bits.
        $commande = new Order();
        $item = $commande->addItem($this->produit(25_000_000), 99);

        self::assertIsInt($item->getLineTotalInCents());
        self::assertSame(2_475_000_000, $commande->getTotalInCents());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function quantites(): iterable
    {
        yield '-1' => [-1, false];
        yield '0' => [0, false];
        yield '1' => [1, true];
        yield '99' => [99, true];
        yield '100' => [100, false];
    }

    #[DataProvider('quantites')]
    public function testLesQuantitesDeLigneSontBorneesDe1A99(int $quantite, bool $acceptee): void
    {
        $commande = new Order();

        if (!$acceptee) {
            $this->expectException(\InvalidArgumentException::class);
        }
        $commande->addItem($this->produit(1000), $quantite);

        if ($acceptee) {
            self::assertSame(1000 * $quantite, $commande->getTotalInCents());
        }
    }

    public function testUneQuantiteRefuseeNeModifiePasLeTotalNiLesLignes(): void
    {
        $commande = new Order();
        $commande->addItem($this->produit(1000), 2);

        try {
            $commande->addItem($this->produit(500), 100);
            self::fail('Une exception était attendue.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame(2000, $commande->getTotalInCents());
        self::assertCount(1, $commande->getItems());
    }

    public function testLeMemeProduitAjouteDeuxFoisFormeDeuxLignesAuTotalCumule(): void
    {
        $produit = $this->produit(2500);
        $commande = new Order();
        $commande->addItem($produit, 2);
        $commande->addItem($produit, 3);

        self::assertCount(2, $commande->getItems());
        self::assertSame(12500, $commande->getTotalInCents());
    }

    public function testLeTotalNeSuitPasUnChangementDePrixDuProduitApresLAjout(): void
    {
        $produit = $this->produit(1000);
        $commande = new Order();
        $commande->addItem($produit, 2);

        $produit->setPriceInCents(9999)->setName('Renommé');
        $commande->addItem($produit, 1);

        self::assertSame(2000 + 9999, $commande->getTotalInCents(), 'La 1re ligne garde son prix figé, la 2e prend le nouveau.');
        self::assertSame(1000, $commande->getItems()->first()->getUnitPriceInCents());
        self::assertSame('Produit', $commande->getItems()->first()->getProductName());
    }
}
