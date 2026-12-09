<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cart;

use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PanierPageTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    public function testPanierVideAffichePanierVide(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Votre panier est vide');
    }

    public function testPanierRempliAfficheLignesEtSousTotal(): void
    {
        $client = static::createClient();
        $a = $this->creerProduit(['name' => 'Clarinette Buffet', 'priceInCents' => 1999, 'stock' => 10]);
        $b = $this->creerProduit(['name' => 'Anche', 'priceInCents' => 33, 'stock' => 10]);
        $this->remplirPanier($client, [$a->getId()->toRfc4122() => 3, $b->getId()->toRfc4122() => 7]);

        $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table', 'Clarinette Buffet');
        self::assertSelectorTextContains('.cart-table', 'Anche');
        self::assertSelectorTextContains('tfoot', '10 articles');
        self::assertSelectorTextNotContains('body', 'Votre panier est vide');
        self::assertSelectorTextContains('tfoot .price', '62,28');
    }

    public function testAnonymeVoitLaMentionConnexionRequise(): void
    {
        $client = static::createClient();
        $produit = $this->creerProduit();
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/fr/panier');

        self::assertSelectorTextContains('body', 'Connexion requise pour passer commande');
    }

    public function testConnecteNeVoitPasLaMentionConnexionRequise(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = $this->creerProduit();
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('body', 'Connexion requise');
    }

    public function testFicheProduitContientLeComposantDAjout(): void
    {
        $client = static::createClient();
        $produit = $this->creerProduit(['stock' => 3]);

        $client->request('GET', '/fr/catalogue/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart');
        self::assertSelectorTextContains('.add-to-cart', 'Ajouter au panier');
    }

    public function testEnTeteContientLeCompteurDuPanier(): void
    {
        $client = static::createClient();
        $a = $this->creerProduit();
        $this->remplirPanier($client, [$a->getId()->toRfc4122() => 4]);

        $client->request('GET', '/fr');

        self::assertSelectorTextContains('header', 'Panier (4');
    }

    public function testLaVueDuPanierChargeLesProduitsEnUneSeuleRequete(): void
    {
        $client = static::createClient();
        $panier = [];
        for ($i = 0; $i < 4; ++$i) {
            $panier[$this->creerProduit()->getId()->toRfc4122()] = 2;
        }
        $this->remplirPanier($client, $panier);
        $client->enableProfiler();

        $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        $profil = $client->getProfile();
        self::assertNotFalse($profil, 'Le profileur doit être actif.');
        $collecteur = $profil->getCollector('db');
        \assert($collecteur instanceof DoctrineDataCollector);
        $requetes = $collecteur->getQueries()['default'] ?? [];
        $requetesProduit = array_filter(
            $requetes,
            static fn (array $q): bool => 1 === preg_match('/FROM product\b/i', $q['sql']),
        );
        self::assertCount(1, $requetesProduit, 'La vue du panier charge tous les produits en une seule requête.');
    }

    public function testPanierAnonymeEstConserveApresConnexion(): void
    {
        $client = static::createClient();
        $limiteur = self::getContainer()->get('cache.rate_limiter');
        $limiteur->clear();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);
        $produit = $this->creerProduit(['stock' => 5]);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 2]);

        $client->request('GET', '/fr/connexion');
        $client->submitForm('Se connecter', ['email' => 'marie@example.com', 'password' => 'un-mot-de-passe-solide']);
        self::assertResponseRedirects('/fr', 302);

        $client->request('GET', '/fr/panier');
        self::assertSelectorTextContains('tfoot', '2 articles', 'Le panier anonyme doit survivre à la connexion.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->lirePanier($client));
    }
}
