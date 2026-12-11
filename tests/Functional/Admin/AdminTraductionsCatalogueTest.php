<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\AppLocale;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office (ADR 0013 § 8) : onglets « Français (référence) » et « Traductions », saisie des trois langues
 * (ContentTranslationsType), validation des longueurs, colonne d'état « Traductions », colonne « Langue » des commandes.
 * Le back-office reste en français.
 */
final class AdminTraductionsCatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecter(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function urlProduit(Product $produit, string $suffixe = ''): string
    {
        return '/admin/product/'.$produit->getId()->toRfc4122().$suffixe;
    }

    /** @param array<string, string> $valeurs */
    private function soumettre(KernelBrowser $client, string $url, string $formulaire, array $valeurs): Crawler
    {
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $client->submit($crawler->filter('form[name="'.$formulaire.'"]')->form($valeurs));
    }

    public function testLeFormulaireProduitAUnOngletFrancaisEtUnOngletTraductions(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne();

        $crawler = $client->request('GET', $this->urlProduit($produit, '/edit'));

        self::assertResponseIsSuccessful();
        $onglets = $crawler->filter('.nav-tabs a, .nav-tabs button')->each(static fn (Crawler $o): string => trim($o->text()));
        self::assertContains('Français (référence)', $onglets);
        self::assertContains('Traductions', $onglets);
        foreach (['English', 'Nederlands', 'Română'] as $langue) {
            self::assertStringContainsString($langue, $crawler->filter('form[name="Product"]')->text(), "Bloc « $langue ».");
        }
        self::assertCount(0, $crawler->filter('[name^="Product[translations][fr]"]'), 'Le français ne se saisit pas dans l\'onglet Traductions.');
        self::assertStringContainsString('Un champ vide s\'affiche en français sur le site.', $crawler->filter('form[name="Product"]')->text());
    }

    public function testEditionDUnProduitAvecLesTroisLangues(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai de concert', 'description' => 'Description française.']);

        $this->soumettre($client, $this->urlProduit($produit, '/edit'), 'Product', [
            'Product[translations][en][name]' => 'Concert nai',
            'Product[translations][en][description]' => 'English description.',
            'Product[translations][nl][name]' => ' Concertnai ',
            'Product[translations][nl][description]' => 'Nederlandse beschrijving.',
            'Product[translations][ro][name]' => 'Nai de concert (ro)',
            'Product[translations][ro][description]' => '',
        ]);

        self::assertResponseRedirects();
        $this->em()->clear();
        $relu = $this->em()->getRepository(Product::class)->find($produit->getId());
        self::assertNotNull($relu);
        self::assertSame([
            'en' => ['name' => 'Concert nai', 'description' => 'English description.'],
            'nl' => ['name' => 'Concertnai', 'description' => 'Nederlandse beschrijving.'],
            'ro' => ['name' => 'Nai de concert (ro)'],
        ], $relu->getTranslations(), 'Valeurs normalisées (espaces, champ vide retiré).');
        self::assertSame('Nai de concert', $relu->getName(), 'Le français est inchangé.');
        self::assertSame([AppLocale::Ro], $relu->getMissingTranslations());
    }

    public function testUnNomTraduitTropLongEstRefuseAvecUneErreurSousLeChamp(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai de concert']);

        $crawler = $this->soumettre($client, $this->urlProduit($produit, '/edit'), 'Product', [
            'Product[translations][ro][name]' => str_repeat('ă', 151),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThan(0, $crawler->filter('#Product_translations_ro_name.is-invalid, .invalid-feedback, .form-error-message')->count(), 'Erreur affichée.');
        self::assertStringContainsString('150', $crawler->filter('form[name="Product"]')->text(), 'Message de longueur maximale.');
        $this->em()->clear();
        self::assertSame([], $this->em()->getRepository(Product::class)->find($produit->getId())?->getTranslations());
    }

    public function testLeNomFrancaisResteObligatoire(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai de concert']);

        $this->soumettre($client, $this->urlProduit($produit, '/edit'), 'Product', [
            'Product[name]' => '',
            'Product[translations][en][name]' => 'Concert nai',
        ]);

        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertSame('Nai de concert', $this->em()->getRepository(Product::class)->find($produit->getId())?->getName());
    }

    public function testLaListeDesProduitsSignaleLesTraductionsManquantes(): void
    {
        $client = $this->connecter();
        ProductFactory::new()->translated()->create(['name' => 'Produit complet']);
        ProductFactory::createOne(['name' => 'Produit partiel', 'translations' => ['en' => ['name' => 'Partial', 'description' => 'Partial.']]]);

        $crawler = $client->request('GET', '/admin/product');

        self::assertResponseIsSuccessful();
        $lignes = $crawler->filter('table tbody tr');
        $etats = [];
        $lignes->each(static function (Crawler $ligne) use (&$etats): void {
            $texte = $ligne->text();
            $etats[str_contains($texte, 'Produit complet') ? 'complet' : 'partiel'] = $texte;
        });
        self::assertStringContainsString('Complètes', $etats['complet']);
        self::assertStringContainsString('Manquantes : nl, ro', $etats['partiel']);
    }

    public function testLaRechercheParNomFrancaisFonctionneToujours(): void
    {
        $client = $this->connecter();
        ProductFactory::new()->translated()->create(['name' => 'Nai de concert']);
        ProductFactory::createOne(['name' => 'Bucium de berger']);

        $crawler = $client->request('GET', '/admin/product', ['query' => 'concert']);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertStringContainsString('Nai de concert', $crawler->filter('table tbody')->text());
    }

    public function testLaPageDetailAfficheLesTraductionsEchappees(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai', 'translations' => ['ro' => ['name' => '<script>alert(1)</script>Nai', 'description' => 'Descriere.']]]);

        $crawler = $client->request('GET', $this->urlProduit($produit));

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Nai', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('Română', $crawler->filter('.content-translations')->text());
        self::assertStringContainsString('Non traduit', $crawler->filter('.content-translations')->text(), 'en et nl absents.');
    }

    public function testLeFlashDAjustementDeStockResteEnFrancaisEtEchappe(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai <b>gras</b>', 'stock' => 5, 'translations' => ['ro' => ['name' => '<script>alert(1)</script>Nai']]]);

        $crawler = $client->request('GET', $this->urlProduit($produit, '/ajuster-stock'));
        $client->submit($crawler->selectButton("Enregistrer l'ajustement")->form(['stock_adjustment[delta]' => '1']));
        $client->followRedirect();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Stock de « Nai &lt;b&gt;gras&lt;/b&gt; » ajusté', $html, 'Nom français, échappé.');
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function testEditionDUneCategorieTraduite(): void
    {
        $client = $this->connecter();
        $categorie = CategoryFactory::createOne(['name' => 'Nais roumains']);

        $this->soumettre($client, '/admin/category/'.$categorie->getId().'/edit', 'Category', [
            'Category[translations][en][name]' => 'Romanian nais',
            'Category[translations][ro][name]' => 'Naiuri românești',
        ]);

        self::assertResponseRedirects();
        $this->em()->clear();
        $relue = $this->em()->getRepository(Category::class)->find($categorie->getId());
        self::assertNotNull($relue);
        self::assertSame(['en' => ['name' => 'Romanian nais'], 'ro' => ['name' => 'Naiuri românești']], $relue->getTranslations());
        self::assertSame('nais-roumains', $relue->getSlug(), 'Slug français inchangé.');

        $crawler = $client->request('GET', '/admin/category');
        self::assertStringContainsString('Manquantes : nl', $crawler->filter('table tbody')->text());
    }

    public function testUnNomDeCategorieTraduitTropLongEstRefuse(): void
    {
        $client = $this->connecter();
        $categorie = CategoryFactory::createOne(['name' => 'Nais roumains']);

        $crawler = $this->soumettre($client, '/admin/category/'.$categorie->getId().'/edit', 'Category', [
            'Category[translations][nl][name]' => str_repeat('a', 101),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('100', $crawler->filter('form[name="Category"]')->text());
    }

    public function testLaListeDesCommandesAfficheLaLangue(): void
    {
        $client = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Nai', 'translations' => ['ro' => ['name' => 'Nai (ro)']]]);
        $commande = OrderFactory::createOne(['user' => UserFactory::createOne(), 'locale' => AppLocale::Ro, 'lines' => [[$produit, 1]]]);

        $crawler = $client->request('GET', '/admin/order');
        self::assertResponseIsSuccessful();
        self::assertContains('Langue', $crawler->filter('table thead th')->each(static fn (Crawler $th): string => trim($th->text())));
        self::assertStringContainsString('Română (ro)', $crawler->filter('table tbody')->text());

        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Română (ro)', $crawler->text());
        self::assertStringContainsString('Nai (ro)', $crawler->text(), 'Lignes copiées dans la langue de la commande.');
    }
}
