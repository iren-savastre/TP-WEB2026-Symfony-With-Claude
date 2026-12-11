<?php

declare(strict_types=1);

namespace App\Tests\Functional\Traductions;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Credits\PhotoCreditCatalog;
use App\Tests\Support\PanierSessionTrait;
use App\Twig\Components\CartLiveComponent;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Contenu du catalogue traduit sur le front (ADR 0013 § 5 et § 11.1) : cartes, filtres de catégories, fiche,
 * « Dernières arrivées », panier (Live Component sous /{_locale}/_components), checkout, page « Crédits photos » ;
 * repli champ par champ sur le français ; slug français dans ?categorie= ; aucune requête SQL de plus ; échappement.
 */
final class CatalogueTraduitTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use PanierSessionTrait;
    use ResetDatabase;

    private const array NOMS = [
        'fr' => 'Nai de concert 22 tubes',
        'en' => 'Concert nai, 22 pipes',
        'nl' => 'Concertnai met 22 pijpen',
        'ro' => 'Nai de concert cu 22 de tuburi',
    ];

    private const array DESCRIPTIONS = [
        'fr' => 'Nai courbe accordé en sol.',
        'en' => 'Curved nai tuned in G.',
        'nl' => 'Gebogen nai, gestemd in G.',
        'ro' => 'Nai curbat, acordat în sol.',
    ];

    private const array CATEGORIES = [
        'fr' => 'Nais roumains',
        'en' => 'Romanian nais',
        'nl' => 'Roemeense nais',
        'ro' => 'Naiuri românești',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array<string, array{name: string, description?: string}> */
    private static function traductions(bool $avecDescription = true): array
    {
        $traductions = [];
        foreach (['en', 'nl', 'ro'] as $langue) {
            $traductions[$langue] = ['name' => self::NOMS[$langue]];
            if ($avecDescription) {
                $traductions[$langue]['description'] = self::DESCRIPTIONS[$langue];
            }
        }

        return $traductions;
    }

    private function categorie(): Category
    {
        return CategoryFactory::createOne([
            'name' => self::CATEGORIES['fr'],
            'translations' => array_map(static fn (string $nom): array => ['name' => $nom], array_diff_key(self::CATEGORIES, ['fr' => true])),
        ]);
    }

    /** @param array<string, mixed> $attributs */
    private function produit(array $attributs = []): Product
    {
        return ProductFactory::createOne($attributs + [
            'category' => $this->categorie(),
            'name' => self::NOMS['fr'],
            'description' => self::DESCRIPTIONS['fr'],
            'brand' => null,
            'stock' => 5,
            'active' => true,
            'translations' => self::traductions(),
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function languesTraduites(): iterable
    {
        yield 'en' => ['en'];
        yield 'nl' => ['nl'];
        yield 'ro' => ['ro'];
    }

    #[DataProvider('languesTraduites')]
    public function testLeCatalogueAfficheLesNomsTraduitsEtLesCategoriesTraduites(string $langue): void
    {
        $this->produit();

        $crawler = $this->client->request('GET', '/'.$langue.'/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSame(self::NOMS[$langue], trim($crawler->filter('.card h3')->text()), 'Nom traduit sur la carte.');
        self::assertStringContainsString(self::NOMS[$langue], (string) $crawler->filter('.card .no-image')->attr('aria-label'), 'aria-label (sans photo) traduit.');
        self::assertStringContainsString(self::CATEGORIES[$langue], $crawler->filter('.card .muted')->text(), 'Catégorie traduite en repli de la marque.');
        $option = $crawler->filter('#f-categorie option[value="nais-roumains"]');
        self::assertCount(1, $option, 'La valeur de l\'option reste le slug français.');
        self::assertSame(self::CATEGORIES[$langue], trim($option->text()), 'Libellé de catégorie traduit.');
        self::assertStringNotContainsString(self::NOMS['fr'], (string) $this->client->getResponse()->getContent());
    }

    public function testLeFiltreDeCategorieGardeLeSlugFrancaisSousRo(): void
    {
        $this->produit();
        $autreCategorie = CategoryFactory::createOne(['name' => 'Buciums', 'translations' => ['ro' => ['name' => 'Buciume']]]);
        ProductFactory::createOne(['category' => $autreCategorie, 'name' => 'Bucium de berger', 'stock' => 2, 'translations' => ['ro' => ['name' => 'Bucium de cioban']]]);

        $crawler = $this->client->request('GET', '/ro/catalogue?categorie=nais-roumains');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.card'), 'Seul le produit de la catégorie filtrée est listé.');
        self::assertSame(self::NOMS['ro'], trim($crawler->filter('.card h3')->text()));
        self::assertCount(1, $crawler->filter('#f-categorie option[value="nais-roumains"][selected]'));
    }

    /** @return iterable<string, array{string}> */
    public static function languesDeFiche(): iterable
    {
        yield 'en' => ['en'];
        yield 'ro' => ['ro'];
    }

    #[DataProvider('languesDeFiche')]
    public function testLaFicheProduitEstTraduite(string $langue): void
    {
        $produit = $this->produit();

        $crawler = $this->client->request('GET', '/'.$langue.'/catalogue/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith(self::NOMS[$langue].' — ', $crawler->filter('title')->text(), 'Titre de la page.');
        self::assertSame(self::NOMS[$langue], trim($crawler->filter('h1')->text()));
        self::assertSame(self::NOMS[$langue], trim($crawler->filter('.breadcrumb [aria-current="page"]')->text()), 'Fil d\'Ariane.');
        self::assertStringContainsString(self::CATEGORIES[$langue], $crawler->filter('.detail dl')->text(), 'Catégorie traduite.');
        self::assertStringContainsString(self::DESCRIPTIONS[$langue], $crawler->filter('.detail')->text(), 'Description traduite.');
        self::assertSame(
            self::getContainer()->get('translator')->trans('product.description', [], 'messages', $langue),
            trim($crawler->filter('.detail h2')->text()),
            'Le titre « Description » reste une clé d\'interface traduite.',
        );
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(self::NOMS['fr'], $html);
        self::assertStringNotContainsString(self::DESCRIPTIONS['fr'], $html);
    }

    public function testUneFicheSansTraductionNeerlandaiseAfficheLeFrancais(): void
    {
        $produit = $this->produit(['translations' => ['en' => ['name' => self::NOMS['en']], 'ro' => ['name' => self::NOMS['ro'], 'description' => self::DESCRIPTIONS['ro']]]]);

        $crawler = $this->client->request('GET', '/nl/catalogue/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame(self::NOMS['fr'], trim($crawler->filter('h1')->text()), 'Repli silencieux sur le nom français.');
        self::assertStringContainsString(self::DESCRIPTIONS['fr'], $crawler->filter('.detail')->text());
        self::assertSame('nl', $crawler->filter('html')->attr('lang'), 'La page reste en néerlandais.');
    }

    public function testUnNomTraduitSansDescriptionTraduiteAfficheLaDescriptionFrancaise(): void
    {
        $produit = $this->produit(['translations' => self::traductions(avecDescription: false)]);

        $crawler = $this->client->request('GET', '/en/catalogue/'.$produit->getId()->toRfc4122());

        self::assertSame(self::NOMS['en'], trim($crawler->filter('h1')->text()));
        self::assertStringContainsString(self::DESCRIPTIONS['fr'], $crawler->filter('.detail')->text(), 'Repli champ par champ.');
    }

    public function testLesDernieresArriveesSontTraduitesEnNeerlandais(): void
    {
        $this->produit();

        $crawler = $this->client->request('GET', '/nl');

        self::assertResponseIsSuccessful();
        self::assertSame(self::NOMS['nl'], trim($crawler->filter('#nouveautes + .grid .card h3, section[aria-labelledby="nouveautes"] .card h3')->first()->text()));
        self::assertStringContainsString(self::CATEGORIES['nl'], $crawler->filter('section[aria-labelledby="nouveautes"] .card .muted')->text());
    }

    public function testLePanierLiveComponentAfficheLeNomRoumainEtLeMessageDAjustementTraduit(): void
    {
        $produit = $this->produit(['stock' => 2]);
        $this->remplirPanier($this->client, [$produit->getId()->toRfc4122() => 5]);
        $this->requeteDeMontage('ro');

        $rendu = (string) $this->createLiveComponent(CartLiveComponent::class, [], $this->client)
            ->setRouteLocale('ro')
            ->render();

        self::assertStringStartsWith('/ro/_components/', (string) parse_url((string) $this->client->getRequest()->getUri(), \PHP_URL_PATH), 'Re-rendu sous le préfixe de langue.');
        self::assertStringContainsString(self::NOMS['ro'], $rendu, 'Nom roumain dans le panier.');
        self::assertStringNotContainsString(self::NOMS['fr'], $rendu);
        $message = self::getContainer()->get('translator')->trans('cart.adjust.capped_stock', ['name' => self::NOMS['ro'], 'count' => 2], 'messages', 'ro');
        self::assertStringContainsString(htmlspecialchars($message, \ENT_QUOTES), $rendu, 'Message d\'ajustement avec le nom roumain.');
    }

    public function testLeRecapitulatifDeCommandeEtLaCommandeRoumaineSontTraduits(): void
    {
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $produit = $this->produit();
        $this->client->loginUser(UserFactory::createOne());
        $this->remplirPanier($this->client, [$produit->getId()->toRfc4122() => 1]);

        $crawler = $this->client->request('GET', '/ro/commande/validation');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::NOMS['ro'], $crawler->filter('main table')->text(), 'Récapitulatif traduit.');

        $formulaire = $crawler->filter('form[name="checkout"]')->form();
        $formulaire->disableValidation();
        $formulaire->setValues([
            'checkout[fullName]' => 'Ioana Popescu',
            'checkout[street]' => 'Strada Lipscani 10',
            'checkout[postalCode]' => '030031',
            'checkout[city]' => 'București',
            'checkout[countryCode]' => 'RO',
        ]);
        $this->client->submit($formulaire);
        self::assertResponseRedirects();

        $commande = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande);
        self::assertSame('ro', $commande->getLocale()->value);
        self::assertSame(self::NOMS['ro'], $commande->getItems()->first()->getProductName(), 'Nom copié dans la langue de la commande.');
    }

    public function testLaPageCreditsPhotosAfficheLeNomDansLaLangueDeLaPage(): void
    {
        $credits = self::getContainer()->get(PhotoCreditCatalog::class)->products();
        self::assertGreaterThanOrEqual(2, \count($credits));
        [$credite, $sansProduit] = $credits;
        $this->produit(['imageFilename' => $credite->file, 'name' => (string) $credite->productName, 'translations' => ['en' => ['name' => 'Credited product in English']]]);

        $crawler = $this->client->request('GET', '/en/credits-photos');

        self::assertResponseIsSuccessful();
        $titres = $crawler->filter('.credit-entry h3')->each(static fn ($h): string => trim($h->text()));
        self::assertContains('Credited product in English', $titres, 'Nom du produit en base, dans la langue de la page.');
        self::assertNotContains($credite->productName, $titres);
        self::assertContains($sansProduit->productName, $titres, 'Aucun produit avec ce fichier : nom français du YAML.');
    }

    public function testLeCatalogueTraduitNeFaitPasPlusDeRequetesQueLeFrancais(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $categorie = CategoryFactory::createOne(['name' => 'Catégorie '.$i, 'translations' => ['ro' => ['name' => 'Categoria '.$i]]]);
            for ($j = 0; $j < 3; ++$j) {
                ProductFactory::createOne(['category' => $categorie, 'brand' => null, 'stock' => 3, 'active' => true, 'translations' => ['ro' => ['name' => "Produs $i-$j"]]]);
            }
        }

        foreach (['/catalogue', ''] as $chemin) {
            $francais = $this->nombreDeRequetes('/fr'.$chemin);
            $roumain = $this->nombreDeRequetes('/ro'.$chemin);
            self::assertLessThanOrEqual($francais, $roumain, "Pas de requête supplémentaire en roumain sur « $chemin » (garde-fou N+1).");
        }
        self::assertLessThanOrEqual(3, $this->nombreDeRequetes('/ro', 'FROM (product|category)\b'), 'Dernières arrivées : catégories jointes, pas une requête par carte.');
    }

    public function testUnNomTraduitHostileEstEchappe(): void
    {
        $hostile = '<script>alert(1)</script>Nai';
        $produit = $this->produit(['translations' => ['ro' => ['name' => $hostile, 'description' => '<img src=x onerror=alert(2)>']]]);
        $echappe = '&lt;script&gt;alert(1)&lt;/script&gt;Nai';

        foreach (['/ro/catalogue', '/ro/catalogue/'.$produit->getId()->toRfc4122()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString($echappe, $html, "Nom échappé sur $url.");
            self::assertStringNotContainsString('<script>alert(1)</script>', $html, "Aucune balise brute sur $url.");
            self::assertStringNotContainsString('<img src=x', $html, "Description échappée sur $url.");
        }

        $this->remplirPanier($this->client, [$produit->getId()->toRfc4122() => 1]);
        $this->requeteDeMontage('ro');
        $rendu = (string) $this->createLiveComponent(CartLiveComponent::class, [], $this->client)->setRouteLocale('ro')->render();
        self::assertStringContainsString($echappe, $rendu, 'Nom échappé dans le panier.');
        self::assertStringNotContainsString('<script>alert(1)</script>', $rendu);
    }

    /** Requête factice pour le montage du composant hors requête (voir ComposantsLiveTest). */
    private function requeteDeMontage(string $langue): void
    {
        $pile = self::getContainer()->get('request_stack');
        if (null === $pile->getMainRequest()) {
            $requete = new Request();
            $requete->setLocale($langue);
            $requete->attributes->set('_locale', $langue);
            $requete->setSession(new Session(new MockArraySessionStorage()));
            $pile->push($requete);
        }
    }

    private function nombreDeRequetes(string $url, string $motif = '.'): int
    {
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $profil = $this->client->getProfile();
        self::assertNotFalse($profil, 'Le profileur doit être actif.');
        $collecteur = $profil->getCollector('db');
        \assert($collecteur instanceof DoctrineDataCollector);

        return \count(array_filter(
            $collecteur->getQueries()['default'] ?? [],
            static fn (array $q): bool => 1 === preg_match('/'.$motif.'/i', $q['sql']),
        ));
    }
}
