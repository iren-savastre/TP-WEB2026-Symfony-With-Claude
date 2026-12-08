<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

#[AllowMockObjectsWithoutExpectations]
final class CartServiceTest extends TestCase
{
    private Session $session;
    private ProductRepository&MockObject $repository;
    private CartService $cart;

    /** @var array<string, Product> */
    private array $catalogue = [];

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $pile = new RequestStack();
        $pile->push($request);

        $this->catalogue = [];
        $this->repository = $this->createMock(ProductRepository::class);
        $this->repository->method('find')->willReturnCallback(
            fn (mixed $id): ?Product => $this->catalogue[$id instanceof Uuid ? $id->toRfc4122() : ''] ?? null,
        );
        $this->repository->method('findByUuids')->willReturnCallback(
            fn (array $uuids): array => array_values(array_filter(array_map(
                fn (Uuid $u): ?Product => $this->catalogue[$u->toRfc4122()] ?? null,
                $uuids,
            ))),
        );

        $this->cart = new CartService($pile, $this->repository);
    }

    private function produit(int $prix = 1000, int $stock = 5, bool $actif = true, string $nom = 'Clarinette'): Product
    {
        $produit = (new Product())->setName($nom)->setPriceInCents($prix)->setStock($stock)->setActive($actif);
        $this->catalogue[$produit->getId()->toRfc4122()] = $produit;

        return $produit;
    }

    public function testAjoutCumuleLesQuantites(): void
    {
        $produit = $this->produit();

        self::assertSame(1, $this->cart->add($produit));
        self::assertSame(3, $this->cart->add($produit, 2));
        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->cart->getQuantities());
    }

    public function testAjoutAccepteUnUuidSeul(): void
    {
        $produit = $this->produit();

        self::assertSame(2, $this->cart->add($produit->getId(), 2));
    }

    public function testAjoutEstPlafonneAuStock(): void
    {
        $produit = $this->produit(stock: 4);

        $this->cart->add($produit, 3);

        self::assertSame(4, $this->cart->add($produit, 3), 'Le cumul est plafonné au stock.');
    }

    #[DataProvider('quantitesNulleOuNegative')]
    public function testAjoutAvecQuantiteInferieureAUnLeveUneException(int $quantite): void
    {
        $produit = $this->produit();

        $this->expectException(\InvalidArgumentException::class);
        $this->cart->add($produit, $quantite);
    }

    /** @return iterable<string, array{int}> */
    public static function quantitesNulleOuNegative(): iterable
    {
        yield 'zéro' => [0];
        yield 'négative' => [-3];
    }

    public function testAjoutDUnProduitInconnuRetourneZeroSansModifierLePanier(): void
    {
        self::assertSame(0, $this->cart->add(new UuidV7()));
        self::assertSame([], $this->cart->getQuantities());
    }

    public function testAjoutDUnProduitInactifOuEpuiseRetourneZero(): void
    {
        self::assertSame(0, $this->cart->add($this->produit(actif: false)));
        self::assertSame(0, $this->cart->add($this->produit(stock: 0)));
        self::assertSame(0, $this->cart->count());
    }

    #[DataProvider('quantitesNulleOuNegative')]
    public function testSetQuantitySupprimeLaLigneSiZeroOuNegatif(int $quantite): void
    {
        $produit = $this->produit();
        $this->cart->add($produit, 2);

        self::assertSame(0, $this->cart->setQuantity($produit, $quantite));
        self::assertSame([], $this->cart->getQuantities());
    }

    public function testSetQuantityRemplaceEtPlafonne(): void
    {
        $produit = $this->produit(stock: 3);

        self::assertSame(2, $this->cart->setQuantity($produit, 2));
        self::assertSame(3, $this->cart->setQuantity($produit, 50), 'Plafonné au stock.');
    }

    public function testSetQuantityRetireUnProduitInactifEpuiseOuIntrouvable(): void
    {
        $actif = $this->produit();
        $this->cart->add($actif, 1);
        $actif->setActive(false);
        self::assertSame(0, $this->cart->setQuantity($actif, 2));
        self::assertSame([], $this->cart->getQuantities(), 'Le produit inactif est retiré.');

        $epuise = $this->produit(stock: 2);
        $this->cart->add($epuise, 1);
        $epuise->setStock(0);
        self::assertSame(0, $this->cart->setQuantity($epuise, 1));
        self::assertSame([], $this->cart->getQuantities(), 'Le produit épuisé est retiré.');

        $inconnu = new UuidV7();
        $this->session->set('cart', [$inconnu->toRfc4122() => 2]);
        self::assertSame(0, $this->cart->setQuantity($inconnu, 1));
        self::assertSame([], $this->cart->getQuantities(), 'Le produit introuvable est retiré.');
    }

    public function testRemoveEtClear(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->cart->add($a);
        $this->cart->add($b, 2);

        $this->cart->remove($a);
        self::assertSame([$b->getId()->toRfc4122() => 2], $this->cart->getQuantities());

        $this->cart->clear();
        self::assertSame([], $this->cart->getQuantities());
        self::assertFalse($this->session->has('cart'), 'La clé de session est supprimée.');
    }

    public function testEntreesInvalidesDeLaSessionSontIgnorees(): void
    {
        $valide = new UuidV7();
        $this->session->set('cart', [
            $valide->toRfc4122() => 2,
            'pas-un-uuid' => 3,
            (new UuidV7())->toRfc4122() => '4',
            (new UuidV7())->toRfc4122() => 0,
            (new UuidV7())->toRfc4122() => -2,
            (new UuidV7())->toRfc4122() => 1.5,
        ]);

        self::assertSame([$valide->toRfc4122() => 2], $this->cart->getQuantities());
        self::assertSame(2, $this->cart->count());
    }

    public function testSessionCorrompueDonneUnPanierVide(): void
    {
        $this->session->set('cart', 'n\'importe quoi');

        self::assertSame([], $this->cart->getQuantities());
        self::assertSame(0, $this->cart->count());
    }

    public function testCountSommeLesQuantitesSansInterrogerLeDepot(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->cart->add($a, 2);
        $this->cart->add($b, 3);

        $this->repository->expects(self::never())->method('findByUuids');

        self::assertSame(5, $this->cart->count());
    }

    public function testBuildViewDUnPanierVide(): void
    {
        $this->repository->expects(self::never())->method('findByUuids');

        $vue = $this->cart->buildView();

        self::assertTrue($vue->isEmpty());
        self::assertSame(0, $vue->subtotalInCents);
        self::assertSame(0, $vue->itemCount);
        self::assertSame([], $vue->messages);
    }

    public function testBuildViewCalculeLeSousTotalEnCentimesEntiers(): void
    {
        $a = $this->produit(prix: 1999, stock: 10, nom: 'Anche');
        $b = $this->produit(prix: 33, stock: 10, nom: 'Bec');
        $this->cart->add($a, 3);
        $this->cart->add($b, 7);

        $vue = $this->cart->buildView();

        self::assertCount(2, $vue->lines);
        self::assertSame(5997, $vue->lines[0]->lineTotalInCents);
        self::assertSame(231, $vue->lines[1]->lineTotalInCents);
        self::assertSame(6228, $vue->subtotalInCents);
        self::assertSame(10, $vue->itemCount);
        self::assertSame([], $vue->messages);
    }

    public function testBuildViewRetireLesArticlesIndisponiblesEtNettoieLaSession(): void
    {
        $bon = $this->produit(prix: 500, stock: 5, nom: 'Bon');
        $inactif = $this->produit(stock: 5, nom: 'Inactif');
        $epuise = $this->produit(stock: 5, nom: 'Epuisé');
        $inconnu = new UuidV7();
        $this->cart->add($bon, 1);
        $this->cart->add($inactif, 1);
        $this->cart->add($epuise, 1);
        $this->session->set('cart', $this->cart->getQuantities() + [$inconnu->toRfc4122() => 2]);
        $inactif->setActive(false);
        $epuise->setStock(0);

        $vue = $this->cart->buildView();

        self::assertCount(1, $vue->lines);
        self::assertSame(500, $vue->subtotalInCents);
        self::assertCount(3, $vue->messages);
        self::assertEquals([
            new TranslatableMessage('cart.adjust.removed_named', ['name' => 'Inactif']),
            new TranslatableMessage('cart.adjust.removed_named', ['name' => 'Epuisé']),
            new TranslatableMessage('cart.adjust.removed'),
        ], $vue->messages);
        self::assertSame([$bon->getId()->toRfc4122() => 1], $this->session->get('cart'), 'La session est nettoyée.');
    }

    public function testBuildViewPlafonneLaQuantiteAuStockEtLeSignale(): void
    {
        $produit = $this->produit(prix: 250, stock: 5, nom: 'Anche');
        $this->cart->add($produit, 5);
        $produit->setStock(2);

        $vue = $this->cart->buildView();

        self::assertSame(2, $vue->lines[0]->quantity);
        self::assertSame(500, $vue->subtotalInCents);
        self::assertEquals([new TranslatableMessage('cart.adjust.capped_stock', ['name' => 'Anche', 'count' => 2])], $vue->messages);
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get('cart'));
    }

    public function testAjoutEstPlafonneA99MemeAvecUnStockSuperieur(): void
    {
        $produit = $this->produit(stock: 500);

        self::assertSame(99, $this->cart->add($produit, 150), 'Le plafond par ligne est de 99.');
        self::assertSame(99, $this->cart->add($produit, 5), 'Un ajout supplémentaire ne dépasse pas 99.');
        self::assertSame([$produit->getId()->toRfc4122() => 99], $this->session->get('cart'));
    }

    public function testSetQuantityEstPlafonneA99(): void
    {
        $produit = $this->produit(stock: 500);

        self::assertSame(99, $this->cart->setQuantity($produit, 100));
    }

    public function testBuildViewRamene100A99EtLeSignale(): void
    {
        $produit = $this->produit(prix: 100, stock: 500, nom: 'Anche');
        $this->session->set('cart', [$produit->getId()->toRfc4122() => 100]);

        $vue = $this->cart->buildView();

        self::assertSame(99, $vue->lines[0]->quantity);
        self::assertSame(9900, $vue->subtotalInCents);
        self::assertEquals([new TranslatableMessage('cart.adjust.capped_max', ['name' => 'Anche', 'count' => 99])], $vue->messages);
        self::assertSame([$produit->getId()->toRfc4122() => 99], $this->session->get('cart'), 'La session est corrigée.');
    }
}
