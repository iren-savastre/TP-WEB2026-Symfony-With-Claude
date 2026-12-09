<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cart;

use App\Entity\Product;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartCounterComponent;
use App\Twig\Components\CartLiveComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ComposantsLiveTest extends WebTestCase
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
     * Le montage initial du composant est exécuté dans le processus de test, hors requête :
     * on fournit une requête factice portant une session vide (les actions, elles, passent par le client).
     *
     * @param array<string, mixed> $donnees
     */
    private function composant(string $classe, array $donnees, KernelBrowser $client): TestLiveComponent
    {
        $pile = self::getContainer()->get('request_stack');
        if (null === $pile->getMainRequest()) {
            $requete = new Request();
            // Une Request nue vaut « en » : sans catalogue en, le repli français masquait ce défaut ; comme la route des composants (_locale: fr).
            $requete->setLocale('fr');
            $requete->attributes->set('_locale', 'fr');
            $requete->setSession(new Session(new MockArraySessionStorage()));
            $pile->push($requete);
        }

        return $this->createLiveComponent($classe, $donnees, $client);
    }

    private function id(Product $produit): string
    {
        return $produit->getId()->toRfc4122();
    }

    // --- AddToCartButtonComponent ---

    public function testAjoutCumuleLesQuantites(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit], $this->client);
        $composant->set('quantity', 3)->call('add');

        self::assertSame([$this->id($produit) => 5], $this->lirePanier($this->client));
    }

    public function testAjoutAvecQuantiteSuperieureAuStockEstPlafonne(): void
    {
        $produit = $this->creerProduit(['stock' => 3]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit], $this->client);
        $composant->set('quantity', 50)->call('add');

        self::assertSame([$this->id($produit) => 3], $this->lirePanier($this->client));
    }

    public function testAjoutAvecQuantiteNulleOuNegativeAjouteUnExemplaire(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit], $this->client);
        $composant->set('quantity', 0)->call('add');
        self::assertSame([$this->id($produit) => 1], $this->lirePanier($this->client), 'Quantité 0 ramenée à 1.');

        $composant->set('quantity', -4)->call('add');
        self::assertSame([$this->id($produit) => 2], $this->lirePanier($this->client), 'Quantité négative ramenée à 1.');
    }

    public function testAjoutEmetLEvenementCartUpdated(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit], $this->client);
        $composant->call('add');

        $this->assertComponentEmitEvent($composant, 'cart:updated');
    }

    public function testAjoutDUnProduitEpuiseAfficheUneErreurSansEvenement(): void
    {
        $produit = $this->creerProduit(['stock' => 0]);
        $this->remplirPanier($this->client, []);

        $composant = $this->composant(AddToCartButtonComponent::class, ['product' => $produit], $this->client);
        $composant->call('add');

        self::assertSame([], $this->lirePanier($this->client));
        self::assertStringContainsString('Ce produit n&#039;est plus disponible.', $composant->render()->toString());
        $this->assertComponentNotEmitEvent($composant, 'cart:updated');
    }

    // --- CartLiveComponent ---

    public function testIncrementEtDecrement(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->call('increment', ['id' => $this->id($produit)]);
        self::assertSame([$this->id($produit) => 3], $this->lirePanier($this->client));

        $composant->call('decrement', ['id' => $this->id($produit)]);
        self::assertSame([$this->id($produit) => 2], $this->lirePanier($this->client));
        $this->assertComponentEmitEvent($composant, 'cart:updated');
    }

    public function testIncrementNeDepassePasLeStock(): void
    {
        $produit = $this->creerProduit(['stock' => 2]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->call('increment', ['id' => $this->id($produit)]);

        self::assertSame([$this->id($produit) => 2], $this->lirePanier($this->client));
    }

    public function testDecrementDepuisUnSupprimeLaLigne(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 1]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->call('decrement', ['id' => $this->id($produit)]);

        self::assertSame([], $this->lirePanier($this->client));
        self::assertStringContainsString('Votre panier est vide', $composant->render()->toString());
    }

    public function testRemoveSupprimeUneLigne(): void
    {
        $a = $this->creerProduit(['stock' => 10]);
        $b = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($a) => 2, $this->id($b) => 1]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->call('remove', ['id' => $this->id($a)]);

        self::assertSame([$this->id($b) => 1], $this->lirePanier($this->client));
    }

    public function testClearViderLePanier(): void
    {
        $a = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($a) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->call('clear');

        self::assertSame([], $this->lirePanier($this->client));
        $this->assertComponentEmitEvent($composant, 'cart:updated');
    }

    public function testIdentifiantInvalideOuHorsPanierNAPasDEffet(): void
    {
        $dans = $this->creerProduit(['stock' => 10]);
        $hors = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($dans) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        foreach (['increment', 'decrement', 'remove'] as $action) {
            $composant->call($action, ['id' => 'pas-un-uuid']);
            $composant->call($action, ['id' => $this->id($hors)]);
        }

        self::assertSame([$this->id($dans) => 2], $this->lirePanier($this->client));
    }

    public function testSaisieDeQuantiteValideEstAppliquee(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->set('quantities', [$this->id($produit) => '7']);

        self::assertSame([$this->id($produit) => 7], $this->lirePanier($this->client));
    }

    public function testSaisieNonNumeriqueEstIgnoree(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->set('quantities', [$this->id($produit) => 'abc']);

        self::assertSame([$this->id($produit) => 2], $this->lirePanier($this->client));
    }

    public function testSaisieZeroSupprimeLaLigne(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->set('quantities', [$this->id($produit) => '0']);

        self::assertSame([], $this->lirePanier($this->client));
    }

    public function testSaisieSuperieureAuStockEstPlafonnee(): void
    {
        $produit = $this->creerProduit(['stock' => 4]);
        $this->remplirPanier($this->client, [$this->id($produit) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->set('quantities', [$this->id($produit) => '99']);

        self::assertSame([$this->id($produit) => 4], $this->lirePanier($this->client));
    }

    public function testSaisieSurUnProduitHorsPanierEstIgnoree(): void
    {
        $dans = $this->creerProduit(['stock' => 10]);
        $hors = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($dans) => 2]);

        $composant = $this->composant(CartLiveComponent::class, [], $this->client);
        $composant->set('quantities', [$this->id($dans) => '2', $this->id($hors) => '3']);

        self::assertSame([$this->id($dans) => 2], $this->lirePanier($this->client), 'Un produit hors panier ne peut pas être injecté.');
    }

    // --- CartCounterComponent ---

    public function testCompteurRefleteLeNombreDArticles(): void
    {
        $a = $this->creerProduit(['stock' => 10]);
        $b = $this->creerProduit(['stock' => 10]);
        $this->remplirPanier($this->client, [$this->id($a) => 2, $this->id($b) => 3]);

        $composant = $this->composant(CartCounterComponent::class, [], $this->client);

        self::assertStringContainsString('Panier (5', $composant->render()->toString());
    }
}
