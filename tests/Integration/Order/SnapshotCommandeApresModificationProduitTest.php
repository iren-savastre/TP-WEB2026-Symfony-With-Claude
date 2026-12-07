<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Le snapshot d'une ligne survit en base à la modification, à la désactivation et à la suppression du produit.
 */
final class SnapshotCommandeApresModificationProduitTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testApresModificationEnBaseDuProduitLaLigneRelueGardeSonSnapshot(): void
    {
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 5, 'imageFilename' => 'r13.jpg']);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 2]],
        ]);
        $idCommande = $commande->getId();

        self::getContainer()->get(Connection::class)->executeStatement(
            "UPDATE product SET name = 'Autre nom', price_in_cents = 1, image_filename = 'autre.jpg', is_active = 0 WHERE id = ?",
            [$produit->getId()->toBinary()],
        );
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $idCommande);
        $ligne = $relue->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame('Clarinette Buffet R13', $ligne->getProductName());
        self::assertSame('r13.jpg', $ligne->getProductImage());
        self::assertSame(129900, $ligne->getUnitPriceInCents());
        self::assertSame(259800, $ligne->getLineTotalInCents());
        self::assertSame(259800, $relue->getTotalInCents());
    }

    public function testApresSuppressionDuProduitLaLigneEtLeTotalSontConserves(): void
    {
        $produit = $this->creerProduit(['name' => 'Piano droit Pleyel', 'priceInCents' => 450000, 'stock' => 1]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::Shipped,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 1]],
        ]);
        $idCommande = $commande->getId();

        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $idCommande);
        $ligne = $relue->getItems()->first();
        self::assertNull($ligne->getProduct(), 'La référence au produit passe à NULL (SET NULL).');
        self::assertSame('Piano droit Pleyel', $ligne->getProductName());
        self::assertSame(450000, $ligne->getUnitPriceInCents());
        self::assertSame(450000, $relue->getTotalInCents());
    }
}
