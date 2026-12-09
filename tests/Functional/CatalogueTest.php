<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\InstrumentFamily;
use App\Tests\Support\CatalogDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    public function testAccueilAfficheLeNomDeLaBoutiqueEtLesDernieresArrivees(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Clarinette Buffet']);

        $client->request('GET', '/fr');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.brand', 'Souffle des Carpates');
        self::assertSelectorTextContains('.grid', 'Clarinette Buffet');
    }

    public function testRacineRedirigeVersLaLangueParDefaut(): void
    {
        $client = static::createClient();

        // Le client de test envoie « en-us » par défaut : on impose l'en-tête pour être déterministe.
        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        self::assertResponseRedirects('/fr', 302, 'La racine doit rediriger (302) vers /fr.');
    }

    /**
     * @return iterable<string, array{string, string}> [Accept-Language, redirection attendue]
     */
    public static function languesDuNavigateur(): iterable
    {
        yield 'ro' => ['ro', '/ro'];
        yield 'ro-RO' => ['ro-RO', '/ro'];
        yield 'ro-MD' => ['ro-MD', '/ro'];
        yield 'ro-RO,en;q=0.8' => ['ro-RO,en;q=0.8', '/ro'];
        yield 'en-US,ro;q=0.9 (ordre du navigateur respecté)' => ['en-US,ro;q=0.9', '/en'];
        yield 'fr-BE,ro;q=0.5' => ['fr-BE,ro;q=0.5', '/fr'];
        yield 'nl-BE' => ['nl-BE', '/nl'];
        yield 'mo (code retiré, non associé au roumain)' => ['mo', '/fr'];
        yield 'mo-MD' => ['mo-MD', '/fr'];
        yield 'de-DE (langue non gérée)' => ['de-DE', '/fr'];
    }

    #[DataProvider('languesDuNavigateur')]
    public function testRacineRedirigeSelonLaLangueDuNavigateur(string $acceptLanguage, string $attendu): void
    {
        $client = static::createClient();

        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => $acceptLanguage]);

        self::assertResponseRedirects($attendu, 302, "Accept-Language « $acceptLanguage » : redirection vers $attendu attendue.");
    }

    public function testCatalogueVideAfficheUnMessageEtAucuneCarte(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('article.card');
        self::assertSelectorTextContains('body', 'Aucun article');
    }

    public function testPaginationDouzeCartesPuisLeReste(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 14; ++$i) {
            $this->creerProduit(['name' => 'Article '.$i]);
        }

        $crawler = $client->request('GET', '/fr/catalogue');
        self::assertResponseIsSuccessful();
        self::assertCount(12, $crawler->filter('article.card'), 'La page 1 contient 12 cartes.');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $client->request('GET', '/fr/catalogue?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('article.card'), 'La page 2 contient les 2 restantes.');
    }

    public function testFiltreParFamilleEtParCategorie(): void
    {
        $client = static::createClient();
        $becs = $this->creerCategorie('Becs');
        $this->creerProduit(['name' => 'Bec clarinette', 'category' => $becs, 'family' => InstrumentFamily::PanFlute]);
        $this->creerProduit(['name' => 'Piano droit', 'family' => InstrumentFamily::Bucium]);

        $crawler = $client->request('GET', '/fr/catalogue?famille=bucium');
        self::assertCount(1, $crawler->filter('article.card'));
        self::assertSelectorTextContains('.grid', 'Piano droit');

        $crawler = $client->request('GET', '/fr/catalogue?categorie=becs');
        self::assertCount(1, $crawler->filter('article.card'));
        self::assertSelectorTextContains('.grid', 'Bec clarinette');
    }

    public function testTriParPrixAfficheDansLOrdreAttendu(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Moyen', 'priceInCents' => 5000]);
        $this->creerProduit(['name' => 'Cher', 'priceInCents' => 90000]);
        $this->creerProduit(['name' => 'Pas cher', 'priceInCents' => 990]);

        $crawler = $client->request('GET', '/fr/catalogue?tri=prix-croissant');
        self::assertSame(
            ['Pas cher', 'Moyen', 'Cher'],
            $crawler->filter('article.card h3')->each(static fn ($n): string => trim($n->text())),
            'Ordre croissant incorrect.',
        );

        $crawler = $client->request('GET', '/fr/catalogue?tri=prix-decroissant');
        self::assertSame(
            ['Cher', 'Moyen', 'Pas cher'],
            $crawler->filter('article.card h3')->each(static fn ($n): string => trim($n->text())),
            'Ordre décroissant incorrect.',
        );
    }

    public function testProduitInactifAbsentDuCatalogueEtFicheEn404(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Visible']);
        $inactif = $this->creerProduit(['name' => 'Caché', 'active' => false]);

        $client->request('GET', '/fr/catalogue');
        self::assertSelectorTextContains('.grid', 'Visible');
        self::assertSelectorTextNotContains('.grid', 'Caché');

        $client->request('GET', '/fr/catalogue/'.$inactif->getId());
        self::assertResponseStatusCodeSame(404, 'Un produit inactif ne doit pas être consultable.');
    }

    public function testStockZeroAfficheEpuise(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Rupture', 'stock' => 0]);

        $client->request('GET', '/fr/catalogue');

        self::assertSelectorTextContains('article.card .soldout', 'Épuisé');
    }

    public function testProduitEnStockNAffichePasEpuise(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Disponible', 'stock' => 10]);

        $client->request('GET', '/fr/catalogue');

        self::assertSelectorNotExists('.soldout');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsInvalides(): iterable
    {
        yield 'famille invalide' => ['/fr/catalogue?famille=tuba'];
        yield 'ancienne famille clarinet' => ['/fr/catalogue?famille=clarinet'];
        yield 'ancienne famille piano' => ['/fr/catalogue?famille=piano'];
        yield 'tri invalide' => ['/fr/catalogue?tri=au-hasard'];
        yield 'page zéro' => ['/fr/catalogue?page=0'];
        yield 'page négative' => ['/fr/catalogue?page=-2'];
        yield 'page non numérique' => ['/fr/catalogue?page=abc'];
        yield 'catégorie invalide' => ['/fr/catalogue?categorie=Mauvaise%20Cat'];
    }

    #[DataProvider('urlsInvalides')]
    public function testParametresInvalidesRenvoient404(string $url): void
    {
        $client = static::createClient();
        $this->creerProduit();

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(404, 'Paramètre invalide : '.$url);
    }

    public function testLeMenuAfficheUnLienParFamilleAvecLibelleTraduitEtAriaCurrent(): void
    {
        $client = static::createClient();
        $this->creerProduit();

        $crawler = $client->request('GET', '/fr/catalogue?famille=bucium');

        self::assertResponseIsSuccessful();
        $nav = $crawler->filter('nav:not(.lang-switcher) .nav');
        $liens = $nav->filter('a[href*="famille="]');
        self::assertCount(\count(InstrumentFamily::cases()), $liens, 'Un lien de menu par famille.');
        self::assertSame(['Flûtes de Pan', 'Buciums'], $liens->each(static fn ($n): string => trim($n->text())));
        self::assertCount(1, $nav->filter('a[aria-current="page"]'), 'Un seul lien actif.');
        self::assertSame('Buciums', trim($nav->filter('a[aria-current="page"]')->text()), 'La famille active porte aria-current.');
    }

    public function testPageHorsPlageRenvoie404(): void
    {
        $client = static::createClient();
        $this->creerProduit();

        $client->request('GET', '/fr/catalogue?page=2');

        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailProduitAfficheNomEtPrixFormate(): void
    {
        $client = static::createClient();
        $produit = $this->creerProduit(['name' => 'Piano à queue', 'priceInCents' => 1234567, 'family' => InstrumentFamily::Bucium]);

        $client->request('GET', '/fr/catalogue/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Piano à queue');
        self::assertSelectorTextContains('.price-large', "12\u{202F}345,67\u{00A0}€");
    }

    public function testDetailUuidInexistantRenvoie404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue/'.new UuidV7());

        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailChaineNonUuidRenvoie404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue/pas-un-uuid');

        self::assertResponseStatusCodeSame(404);
    }

    public function testProduitSansImageAfficheLeRepliPasDePhoto(): void
    {
        $client = static::createClient();
        $produit = $this->creerProduit(['name' => 'Sans photo', 'imageFilename' => null]);

        $client->request('GET', '/fr/catalogue');
        self::assertSelectorTextContains('article.card .no-image', 'Pas de photo');

        $client->request('GET', '/fr/catalogue/'.$produit->getId());
        self::assertSelectorTextContains('.detail .no-image', 'Pas de photo');
    }
}
