<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Service\Catalog\Exception\StockAdjustmentException;
use App\Service\Catalog\StockAdjuster;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StockAdjusterTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    public function testLeDeltaEstRelatifALaValeurEnBase(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        // Un paiement concurrent a décrémenté le stock en base alors que l'objet en mémoire est périmé.
        self::getContainer()->get(Connection::class)
            ->executeStatement('UPDATE product SET stock = 6 WHERE id = ?', [$produit->getId()->toBinary()]);

        $nouveau = self::getContainer()->get(StockAdjuster::class)->adjust($produit, 4);

        self::assertSame(10, $nouveau, "Le delta s'applique au stock en base (6), pas à la valeur périmée (10).");
        self::assertSame(10, (int) self::getContainer()->get(Connection::class)
            ->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]));
    }

    public function testRefusSousZeroSansModificationNiFermetureDeLEntityManager(): void
    {
        $produit = $this->creerProduit(['stock' => 2]);
        $service = self::getContainer()->get(StockAdjuster::class);

        try {
            $service->adjust($produit, -3);
            self::fail('Une StockAdjustmentException était attendue.');
        } catch (StockAdjustmentException) {
        }

        self::assertTrue(self::getContainer()->get(EntityManagerInterface::class)->isOpen());
        self::assertSame(2, (int) self::getContainer()->get(Connection::class)
            ->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]));
    }
}
