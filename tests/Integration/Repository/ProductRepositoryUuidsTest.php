<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Tests\Support\CatalogDonneesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryUuidsTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function repo(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    public function testListeVideRetourneUnTableauVide(): void
    {
        self::assertSame([], $this->repo()->findByUuids([]));
    }

    public function testUuidInconnusSontIgnores(): void
    {
        $produit = $this->creerProduit();

        self::assertSame([], $this->repo()->findByUuids([new UuidV7()]), 'Aucun UUID connu : liste vide.');

        $trouves = $this->repo()->findByUuids([new UuidV7(), $produit->getId()]);
        self::assertCount(1, $trouves);
        self::assertTrue($produit->getId()->equals($trouves[0]->getId()));
    }

    public function testPlusieursUuidRetournentLesProduitsCorrespondants(): void
    {
        $a = $this->creerProduit();
        $b = $this->creerProduit();
        $this->creerProduit();

        $trouves = $this->repo()->findByUuids([$a->getId(), $b->getId()]);

        $ids = array_map(static fn (Product $p): string => $p->getId()->toRfc4122(), $trouves);
        $attendus = [$a->getId()->toRfc4122(), $b->getId()->toRfc4122()];
        sort($ids);
        sort($attendus);
        self::assertSame($attendus, $ids, 'Seuls les deux produits demandés sont retournés.');
    }
}
