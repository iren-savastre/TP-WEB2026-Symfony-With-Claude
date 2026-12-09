<?php

declare(strict_types=1);

namespace App\Tests\Functional\Traductions;

use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Rendu du front en anglais et en néerlandais (ADR 0008, lot 3) : textes, langue du document, prix, pays.
 */
final class LanguesFrontTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accueils(): iterable
    {
        yield 'fr' => ['fr', 'Dernières arrivées'];
        yield 'en' => ['en', 'Latest arrivals'];
        yield 'nl' => ['nl', 'Nieuw binnen'];
    }

    #[DataProvider('accueils')]
    public function testAccueilDansLaLangueDeLUrl(string $locale, string $texte): void
    {
        $client = static::createClient();

        $client->request('GET', '/'.$locale);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$locale.'"]');
        self::assertSelectorTextContains('main', $texte);
        self::assertSelectorTextContains('.brand', 'Souffle des Carpates');
    }

    #[DataProvider('accueils')]
    public function testLeNomDeLaBoutiqueApparaitEnTeteEtPiedDePageSansCleBrute(string $locale, string $texteAccueil): void
    {
        $client = static::createClient();

        $client->request('GET', '/'.$locale);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $texteAccueil);
        self::assertSelectorTextContains('.brand', 'Souffle des Carpates');
        self::assertSelectorTextContains('.site-footer', 'Souffle des Carpates');
        self::assertSelectorTextNotContains('body', '{shop_name}');
        self::assertSelectorTextNotContains('body', 'brand.name');
        self::assertSelectorTextNotContains('body', 'layout.footer.tagline');
    }

    public function testLeCatalogueAfficheLePrixALAnglaise(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Piano Pleyel', 'priceInCents' => 123456]);

        $client->request('GET', '/en/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.grid', '€1,234.56');
        self::assertSelectorTextContains('body', '1 item');
    }

    public function testLeCatalogueAfficheLePrixAuNeerlandais(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Piano Pleyel', 'priceInCents' => 123456]);

        $client->request('GET', '/nl/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.grid', "€\u{00A0}1.234,56");
        self::assertSelectorTextContains('body', '1 artikel');
    }

    public function testLeCatalogueFrancaisGardeLeFormatHistorique(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Piano Pleyel', 'priceInCents' => 123456]);

        $client->request('GET', '/fr/catalogue');

        self::assertSelectorTextContains('.grid', "1\u{202F}234,56\u{00A0}€");
    }

    public function testLeSelecteurDeLangueGardeLaQueryStringSansLesParametresReserves(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/fr/catalogue?famille=bucium&_fragment=piege&_locale=nl');

        self::assertResponseIsSuccessful();
        self::assertSame('/en/catalogue?famille=bucium', $crawler->filter('a[hreflang="en"]')->attr('href'));
        self::assertSame(
            'http://localhost/nl/catalogue?famille=bucium',
            $crawler->filter('link[rel="alternate"][hreflang="nl"]')->attr('href'),
        );
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function pagesDeCommande(): iterable
    {
        yield 'fr' => ['fr', 'Valider ma commande', 'Pays-Bas', 'Belgique'];
        yield 'en' => ['en', 'Place my order', 'Netherlands', 'Belgium'];
        yield 'nl' => ['nl', 'Bestelling afronden', 'Nederland', 'België'];
    }

    #[DataProvider('pagesDeCommande')]
    public function testLesPaysDuFormulaireDeCommandeSontDansLaLangueDeLaRequete(string $locale, string $bouton, string $paysNl, string $paysBe): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13']);
        $client->loginUser($utilisateur);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $crawler = $client->request('GET', '/'.$locale.'/commande/validation');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$locale.'"]');
        self::assertCount(1, $crawler->selectButton($bouton));
        $options = $crawler->filter('select[name="checkout[countryCode]"] option')->each(
            static fn ($option): string => trim($option->text()),
        );
        self::assertContains($paysNl, $options);
        self::assertContains($paysBe, $options);
    }
}
