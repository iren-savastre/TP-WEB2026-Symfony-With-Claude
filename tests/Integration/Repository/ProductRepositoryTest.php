<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Dto\Catalog\CatalogQuery;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\ProductSort;
use App\Repository\ProductRepository;
use App\Tests\Support\CatalogDonneesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function repo(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    /**
     * @param list<Product> $produits
     *
     * @return list<string>
     */
    private function noms(array $produits): array
    {
        return array_map(static fn (Product $p): string => $p->getName(), $produits);
    }

    public function testFiltreParFamille(): void
    {
        $this->creerProduit(['name' => 'Clarinette A', 'family' => InstrumentFamily::PanFlute]);
        $this->creerProduit(['name' => 'Piano B', 'family' => InstrumentFamily::Bucium]);

        [$produits, $total] = $this->repo()->searchCatalog(new CatalogQuery(famille: InstrumentFamily::Bucium), 12);

        self::assertSame(['Piano B'], $this->noms($produits));
        self::assertSame(1, $total, 'Le total doit refléter le filtre famille.');
    }

    public function testFiltreParCategorie(): void
    {
        $becs = $this->creerCategorie('Becs');
        $anches = $this->creerCategorie('Anches');
        $this->creerProduit(['name' => 'Bec 1', 'category' => $becs]);
        $this->creerProduit(['name' => 'Anche 1', 'category' => $anches]);

        [$produits, $total] = $this->repo()->searchCatalog(new CatalogQuery(categorie: 'becs'), 12);

        self::assertSame(['Bec 1'], $this->noms($produits));
        self::assertSame(1, $total);
    }

    public function testCombinaisonFamilleEtCategorie(): void
    {
        $accessoires = $this->creerCategorie('Accessoires');
        $this->creerProduit(['name' => 'Acc clarinette', 'category' => $accessoires, 'family' => InstrumentFamily::PanFlute]);
        $this->creerProduit(['name' => 'Acc piano', 'category' => $accessoires, 'family' => InstrumentFamily::Bucium]);
        $this->creerProduit(['name' => 'Autre piano', 'family' => InstrumentFamily::Bucium]);

        [$produits, $total] = $this->repo()->searchCatalog(
            new CatalogQuery(famille: InstrumentFamily::Bucium, categorie: 'accessoires'),
            12,
        );

        self::assertSame(['Acc piano'], $this->noms($produits));
        self::assertSame(1, $total);
    }

    public function testTriParPrixCroissantEtDecroissant(): void
    {
        $this->creerProduit(['name' => 'Moyen', 'priceInCents' => 5000]);
        $this->creerProduit(['name' => 'Cher', 'priceInCents' => 90000]);
        $this->creerProduit(['name' => 'Bon marché', 'priceInCents' => 990]);

        [$asc] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::PriceAsc), 12);
        [$desc] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::PriceDesc), 12);

        self::assertSame(['Bon marché', 'Moyen', 'Cher'], $this->noms($asc), 'Tri croissant incorrect.');
        self::assertSame(['Cher', 'Moyen', 'Bon marché'], $this->noms($desc), 'Tri décroissant incorrect.');
    }

    public function testTriParNouveautes(): void
    {
        $this->creerProduit(['name' => 'Ancien'], '2026-01-01 10:00:00');
        $this->creerProduit(['name' => 'Récent'], '2026-06-01 10:00:00');
        $this->creerProduit(['name' => 'Intermédiaire'], '2026-03-01 10:00:00');

        [$produits] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::Newest), 12);

        self::assertSame(['Récent', 'Intermédiaire', 'Ancien'], $this->noms($produits));
    }

    public function testPaginationEtTotal(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->creerProduit(['name' => 'Produit '.$i, 'priceInCents' => $i * 1000]);
        }

        [$page1, $total1] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::PriceAsc, page: 1), 2);
        [$page3, $total3] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::PriceAsc, page: 3), 2);
        [$page4, $total4] = $this->repo()->searchCatalog(new CatalogQuery(tri: ProductSort::PriceAsc, page: 4), 2);

        self::assertSame(['Produit 1', 'Produit 2'], $this->noms($page1));
        self::assertSame(['Produit 5'], $this->noms($page3), 'La dernière page contient le reste.');
        self::assertSame([], $page4, 'Une page hors plage est vide.');
        self::assertSame(5, $total1);
        self::assertSame(5, $total3);
        self::assertSame(5, $total4);
    }

    public function testExclutLesProduitsInactifs(): void
    {
        $this->creerProduit(['name' => 'Actif']);
        $this->creerProduit(['name' => 'Inactif', 'active' => false]);

        [$produits, $total] = $this->repo()->searchCatalog(new CatalogQuery(), 12);

        self::assertSame(['Actif'], $this->noms($produits));
        self::assertSame(1, $total, 'Les inactifs ne comptent pas dans le total.');
    }

    public function testFindLatestActiveExclutInactifsEtEpuisesEtRespecteLaLimite(): void
    {
        $this->creerProduit(['name' => 'P1'], '2026-01-01 10:00:00');
        $this->creerProduit(['name' => 'P2'], '2026-02-01 10:00:00');
        $this->creerProduit(['name' => 'P3'], '2026-03-01 10:00:00');
        $this->creerProduit(['name' => 'Inactif', 'active' => false], '2026-04-01 10:00:00');
        $this->creerProduit(['name' => 'Épuisé', 'stock' => 0], '2026-05-01 10:00:00');

        $produits = $this->repo()->findLatestActive(2);

        self::assertSame(['P3', 'P2'], $this->noms($produits), 'Les 2 plus récents actifs et en stock, du plus récent au plus ancien.');
        self::assertCount(3, $this->repo()->findLatestActive(10), 'Inactif et épuisé exclus.');
    }
}
