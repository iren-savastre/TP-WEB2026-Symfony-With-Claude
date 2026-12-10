<?php

declare(strict_types=1);

namespace App\Tests\Functional\Traductions;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Nom de la boutique traduit (amendement de l'ADR 0009, 2026-12-10) : une seule source, la clé « brand.name » du
 * domaine « messages », affichée dans la langue de l'URL partout sur le front ; le back-office reste en français.
 */
final class NomBoutiqueTraduitTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string MOT_DE_PASSE = 'Xk9#vQ2!mLw7Zr4pT';

    /** Noms validés par l'utilisateur. */
    private const array NOMS = [
        'fr' => 'Souffle des Carpates',
        'en' => 'Breath of the Carpathians',
        'nl' => 'Adem van de Karpaten',
        'ro' => 'Suflul Carpaților',
    ];

    /**
     * @return iterable<string, array{string, string}> [langue, nom attendu]
     */
    public static function noms(): iterable
    {
        foreach (self::NOMS as $langue => $nom) {
            yield $langue => [$langue, $nom];
        }
    }

    private function traduire(string $cle, string $langue): string
    {
        return self::getContainer()->get(TranslatorInterface::class)->trans($cle, [], 'messages', $langue);
    }

    private function assertAucunNomDUneAutreLangue(string $langue): void
    {
        foreach (self::NOMS as $autreLangue => $autre) {
            if ($autreLangue !== $langue) {
                self::assertSelectorTextNotContains('body', $autre, "Nom « $autreLangue » absent de la page « $langue ».");
            }
        }
    }

    #[DataProvider('noms')]
    public function testLeCatalogueTraduitLeNomDeLaBoutiqueSelonLesValeursValidees(string $langue, string $nom): void
    {
        self::bootKernel();

        self::assertSame($nom, $this->traduire('brand.name', $langue));
    }

    public function testLeNomRoumainUtiliseLaVirguleSouscriteEtJamaisLaCedille(): void
    {
        self::assertStringContainsString("\u{021B}", self::NOMS['ro'], 'ț à virgule souscrite (U+021B).');
        self::assertStringNotContainsString("\u{0163}", self::NOMS['ro'], 'Jamais ţ à cédille (U+0163).');
    }

    #[DataProvider('noms')]
    public function testLAccueilAfficheLeNomDansLaLangueDeLUrlPartout(string $langue, string $nom): void
    {
        $client = static::createClient();

        $client->request('GET', '/'.$langue);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.brand', $nom, 'En-tête.');
        self::assertSelectorTextContains('title', $nom, 'Titre du document.');
        self::assertSelectorTextContains('.hero', $nom, 'Texte d\'accueil ({shop_name}).');
        self::assertSelectorTextContains('.site-footer', $nom, 'Pied de page ({shop_name}).');
        $this->assertAucunNomDUneAutreLangue($langue);
    }

    #[DataProvider('noms')]
    public function testLeTitreDUnePageInterieureFinitParLeNomTraduit(string $langue, string $nom): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/'.$langue.'/catalogue');

        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('— '.$nom, trim($crawler->filter('title')->text()));
        $this->assertAucunNomDUneAutreLangue($langue);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bienvenues(): iterable
    {
        yield 'en' => ['en', 'Welcome to Breath of the Carpathians, Camille!'];
        yield 'ro' => ['ro', 'Bine ați venit la Suflul Carpaților, Camille!'];
        yield 'nl' => ['nl', 'Welkom bij Adem van de Karpaten, Camille!'];
    }

    #[DataProvider('bienvenues')]
    public function testLeFlashDeBienvenueCiteLeNomDansLaLangueDeLInscription(string $langue, string $attendu): void
    {
        $client = $this->clientInscription();

        $crawler = $client->request('GET', '/'.$langue.'/inscription');
        $client->submit($crawler->filter('form[name="registration"]')->form([
            'registration[firstName]' => 'Camille',
            'registration[lastName]' => 'Durand',
            'registration[email]' => 'camille@example.com',
            'registration[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration[plainPassword][second]' => self::MOT_DE_PASSE,
        ]));

        self::assertResponseRedirects('/'.$langue);
        $client->followRedirect();
        self::assertSelectorTextSame('.flash-success', $attendu);
    }

    public function testLeBackOfficeResteEnFrancaisApresUneVisiteDuFrontEnAnglais(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $client->request('GET', '/en');
        self::assertSelectorTextSame('.brand', self::NOMS['en']);

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextContains('body', 'Tableau de bord');
        $this->assertAucunNomDUneAutreLangue('fr');
    }

    private function clientInscription(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }
}
