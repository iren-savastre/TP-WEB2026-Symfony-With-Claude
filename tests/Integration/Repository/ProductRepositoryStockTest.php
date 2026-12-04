<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Décrément atomique du stock et verrouillage des produits d'une commande.
 */
final class ProductRepositoryStockTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /**
     * @return iterable<string, array{int, int, bool, int}>
     */
    public static function decrements(): iterable
    {
        yield 'stock supérieur' => [5, 2, true, 3];
        yield 'stock égal à la quantité' => [3, 3, true, 0];
        yield 'stock inférieur' => [2, 3, false, 2];
        yield 'stock nul' => [0, 1, false, 0];
    }

    #[DataProvider('decrements')]
    public function testDecrementStock(int $stock, int $quantite, bool $attendu, int $stockFinal): void
    {
        $produit = $this->creerProduit(['stock' => $stock]);

        $resultat = $this->repository()->decrementStock($produit->getId(), $quantite);

        self::assertSame($attendu, $resultat);
        self::assertSame($stockFinal, $this->stockEnBase($produit), 'Stock final en base.');
    }

    public function testDecrementStockNeToucheQueLeProduitVise(): void
    {
        $cible = $this->creerProduit(['stock' => 5]);
        $voisin = $this->creerProduit(['stock' => 5]);

        $this->repository()->decrementStock($cible->getId(), 2);

        self::assertSame(5, $this->stockEnBase($voisin));
    }

    public function testLockForOrderRenvoieLesProduitsTriesParIdentifiant(): void
    {
        $premier = $this->creerProduit(['stock' => 5]);
        $deuxieme = $this->creerProduit(['stock' => 5]);
        $troisieme = $this->creerProduit(['stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::PendingPayment,
            'lines' => [[$troisieme, 1], [$premier, 1], [$deuxieme, 1]],
        ]);

        $produits = $this->em()->wrapInTransaction(fn (): array => $this->repository()->lockForOrder($commande));

        self::assertCount(3, $produits);
        $ids = array_map(static fn (Product $p): string => $p->getId()->toRfc4122(), $produits);
        $attendu = [$premier->getId()->toRfc4122(), $deuxieme->getId()->toRfc4122(), $troisieme->getId()->toRfc4122()];
        sort($attendu);
        self::assertSame($attendu, $ids, 'Tri par identifiant pour un ordre de verrouillage constant.');
    }

    public function testLockForOrderRelitLeStockEnBaseSansSeFierALIdentityMap(): void
    {
        $produit = $this->creerProduit(['stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::PendingPayment,
            'lines' => [[$produit, 1]],
        ]);
        $this->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);
        self::assertSame(5, $produit->getStock(), 'Précondition : l\'entité en mémoire est périmée.');

        $this->em()->wrapInTransaction(fn (): array => $this->repository()->lockForOrder($commande));

        self::assertSame(1, $produit->getStock(), 'lockForOrder doit rafraîchir l\'entité.');
    }

    public function testLockForOrderSansProduitLieRenvoieUneListeVide(): void
    {
        $produit = $this->creerProduit(['stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::PendingPayment,
            'lines' => [[$produit, 1]],
        ]);
        $id = $commande->getId();
        $this->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
        $this->em()->clear();
        $commande = $this->em()->find(Order::class, $id);

        self::assertSame([], $this->repository()->lockForOrder($commande), 'Le produit supprimé n\'a plus de lien (SET NULL).');
    }

    public function testLockForOrderSansLigneRenvoieUneListeVide(): void
    {
        $commande = OrderFactory::createOne(['user' => UserFactory::createOne(), 'status' => OrderStatus::Cart]);

        self::assertSame([], $this->repository()->lockForOrder($commande));
    }
}
