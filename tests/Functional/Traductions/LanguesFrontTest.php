<?php

declare(strict_types=1);

namespace App\Tests\Functional\Traductions;

use App\Dto\Checkout\CheckoutData;
use App\Enum\AppLocale;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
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
     * @return iterable<string, array{string, ?string}> [langue, titre des nouveautés (null : issu du traducteur, le roumain est en cours de relecture)]
     */
    public static function accueils(): iterable
    {
        yield 'fr' => ['fr', 'Dernières arrivées'];
        yield 'en' => ['en', 'Latest arrivals'];
        yield 'nl' => ['nl', 'Nieuw binnen'];
        yield 'ro' => ['ro', null];
    }

    private function traduire(string $cle, string $locale): string
    {
        $traducteur = self::getContainer()->get(TranslatorInterface::class);
        $texte = $traducteur->trans($cle, [], 'messages', $locale);
        self::assertNotSame($cle, $texte, "Clé « $cle » non traduite en $locale.");

        return $texte;
    }

    #[DataProvider('accueils')]
    public function testAccueilDansLaLangueDeLUrl(string $locale, ?string $texte): void
    {
        $client = static::createClient();
        $texte ??= $this->traduire('home.latest.title', $locale);

        $client->request('GET', '/'.$locale);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$locale.'"]');
        self::assertSelectorTextContains('main', $texte);
        self::assertSelectorTextSame('.brand', $this->traduire('brand.name', $locale), 'Nom de la boutique dans la langue de l\'URL.');
    }

    #[DataProvider('accueils')]
    public function testLeNomDeLaBoutiqueApparaitEnTeteEtPiedDePageSansCleBrute(string $locale, ?string $texteAccueil): void
    {
        $client = static::createClient();
        $texteAccueil ??= $this->traduire('home.latest.title', $locale);

        $client->request('GET', '/'.$locale);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $texteAccueil);
        $nom = $this->traduire('brand.name', $locale);
        self::assertSelectorTextSame('.brand', $nom);
        self::assertSelectorTextContains('.site-footer', $nom);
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

    public function testLeCatalogueAfficheLePrixAuRoumain(): void
    {
        $client = static::createClient();
        $this->creerProduit(['name' => 'Piano Pleyel', 'priceInCents' => 123456]);

        $client->request('GET', '/ro/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="ro"]');
        self::assertSelectorTextContains('.grid', "1.234,56\u{00A0}€");
        self::assertSelectorTextNotContains('body', 'catalog.count');
    }

    public function testLAccueilRoumainNeContientNiTexteFrancaisNiCleBrute(): void
    {
        $client = static::createClient();

        $client->request('GET', '/ro');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', $this->traduire('home.latest.title', 'fr'));
        self::assertSelectorTextNotContains('body', 'home.latest.title');
        self::assertSelectorTextNotContains('body', '{shop_name}');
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
     * @return iterable<string, array{string, ?string, string, string}> [langue, bouton (null : issu du traducteur), pays NL, pays BE]
     */
    public static function pagesDeCommande(): iterable
    {
        yield 'fr' => ['fr', 'Valider ma commande', 'Pays-Bas', 'Belgique'];
        yield 'en' => ['en', 'Place my order', 'Netherlands', 'Belgium'];
        yield 'nl' => ['nl', 'Bestelling afronden', 'Nederland', 'België'];
        // Roumain : noms ICU (indépendants de la relecture) et bouton issu du traducteur.
        yield 'ro' => ['ro', null, Countries::getName('NL', 'ro'), Countries::getName('BE', 'ro')];
    }

    #[DataProvider('pagesDeCommande')]
    public function testLesPaysDuFormulaireDeCommandeSontDansLaLangueDeLaRequete(string $locale, ?string $bouton, string $paysNl, string $paysBe): void
    {
        $client = static::createClient();
        $bouton ??= $this->traduire('checkout.submit', $locale);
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function langues(): iterable
    {
        foreach (AppLocale::values() as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('langues')]
    public function testLeFormulaireProposeExactementLesCinqPaysLivrablesDansLaLangueDeLaRequete(string $locale): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13']);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $crawler = $client->request('GET', '/'.$locale.'/commande/validation');

        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="checkout[countryCode]"] option');
        self::assertCount(5, $options, 'Le formulaire propose exactement les cinq pays livrables.');
        $codes = $options->each(static fn ($option): string => (string) $option->attr('value'));
        $noms = $options->each(static fn ($option): string => trim($option->text()));
        self::assertEqualsCanonicalizing(['FR', 'BE', 'LU', 'NL', 'RO'], $codes);
        self::assertEqualsCanonicalizing(array_map(static fn (string $code): string => Countries::getName($code, $locale), $codes), $noms);
    }

    #[DataProvider('langues')]
    public function testLeTexteDInformationCiteChaquePaysLivrableDansLaLangueDeLaRequete(string $locale): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13']);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/'.$locale.'/commande/validation');

        self::assertResponseIsSuccessful();
        $info = $this->traduire('checkout.address.info', $locale);
        foreach (CheckoutData::DELIVERY_COUNTRIES as $code) {
            $nom = Countries::getName($code, $locale);
            self::assertStringContainsString($nom, $info, "Le texte d'information ($locale) doit citer « $nom ».");
        }
        self::assertSelectorTextContains('body', $info);
    }
}
