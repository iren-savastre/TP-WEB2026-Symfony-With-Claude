<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cart;

use App\Entity\Product;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartLiveComponent;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Cas limites des composants Live du panier (complète ComposantsLiveTest).
 */
final class ComposantsLiveLimitesTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use PanierSessionTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function composant(string $classe, array $donnees): TestLiveComponent
    {
        $pile = self::getContainer()->get('request_stack');
        if (null === $pile->getMainRequest()) {
            $requete = new Request();
            // Une Request nue vaut « en » : on reproduit la locale de la route des composants (_locale: fr).
            $requete->setLocale('fr');
            $requete->attributes->set('_locale', 'fr');
            $requete->setSession(new Session(new MockArraySessionStorage()));
            $pile->push($requete);
        }

        return $this->createLiveComponent($classe, $donnees, $this->client);
    }

    private function id(Product $produit): string
    {
        return $produit->getId()->toRfc4122();
    }

    public function testAjoutDUnProduitDesactiveEstRefuse(): void
    {
        $produit = $this->creerProduit(['stock' => 5, 'active' => false]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit]);
        $composant->call('add');

        self::assertSame([], $this->lirePanier($this->client));
        self::assertStringContainsString('plus disponible', $composant->render()->toString());
        $this->assertComponentNotEmitEvent($composant, 'cart:updated');
    }

    public function testAjoutDUnProduitSupprimeEntreLAffichageEtLeClicEstRefuse(): void
    {
        $produit = $this->creerProduit(['stock' => 5]);
        $this->remplirPanier($this->client, []);
        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit]);

        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
        $composant->call('add');

        self::assertSame([], $this->lirePanier($this->client));
        $this->assertComponentNotEmitEvent($composant, 'cart:updated');
    }

    public function testAjoutPlafonneA99MemeAvecUnGrosStockEtLeSignale(): void
    {
        $produit = $this->creerProduit(['stock' => 150]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit]);
        $composant->set('quantity', 120)->call('add');
        self::assertSame([$this->id($produit) => 99], $this->lirePanier($this->client));

        $composant->call('add');
        self::assertSame([$this->id($produit) => 99], $this->lirePanier($this->client), 'Un second ajout ne dépasse pas 99.');
        self::assertStringContainsString('Quantité limitée', $composant->render()->toString());
    }

    public function testIncrementDepuis99NeDepassePasLePlafond(): void
    {
        $produit = $this->creerProduit(['stock' => 150]);
        $this->remplirPanier($this->client, [$this->id($produit) => 99]);

        $composant = $this->composant(CartLiveComponent::class, []);
        $composant->call('increment', ['id' => $this->id($produit)]);

        self::assertSame([$this->id($produit) => 99], $this->lirePanier($this->client));
    }

    public function testUneSaisieDe100EstRamenee99(): void
    {
        $produit = $this->creerProduit(['stock' => 150]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, []);
        $composant->set('quantities', [$this->id($produit) => '100']);

        self::assertSame([$this->id($produit) => 99], $this->lirePanier($this->client));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function saisiesInvalides(): iterable
    {
        yield 'décimale' => ['2.5'];
        yield 'virgule' => ['2,5'];
        yield 'notation scientifique' => ['1e1'];
        yield 'vide' => [''];
    }

    #[DataProvider('saisiesInvalides')]
    public function testUneSaisieNonEntiereLaisseLaQuantiteInchangee(mixed $saisie): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, []);
        $composant->set('quantities', [$this->id($produit) => $saisie]);

        self::assertSame([$this->id($produit) => 2], $this->lirePanier($this->client));
    }

    public function testUneSaisieNegativeSupprimeLaLigne(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, []);
        $composant->set('quantities', [$this->id($produit) => '-3']);

        self::assertSame([], $this->lirePanier($this->client));
    }

    public function testUnProduitDesactiveApresSonAjoutDisparaitDuPanierALIncrement(): void
    {
        $actif = $this->creerProduit(['stock' => 10]);
        $desactive = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($actif) => 1, $this->id($desactive) => 1]);
        $composant = $this->composant(CartLiveComponent::class, []);

        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET is_active = 0 WHERE id = ?', [$desactive->getId()->toBinary()]);
        $composant->call('increment', ['id' => $this->id($desactive)]);

        self::assertSame([$this->id($actif) => 1], $this->lirePanier($this->client));
    }
}
