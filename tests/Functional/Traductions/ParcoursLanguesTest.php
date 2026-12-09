<?php

declare(strict_types=1);

namespace App\Tests\Functional\Traductions;

use App\Entity\Order;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Parcours de bout en bout en anglais et en néerlandais (ADR 0008, lot 5) : contrôle d'accès, inscription,
 * passage de commande et paiement simulé, avec textes, erreurs de validation et messages flash traduits.
 * CSRF stateless : l'en-tête Origin doit correspondre à l'hôte, le jeton littéral du paiement est « csrf-token ».
 */
final class ParcoursLanguesTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Xk9#vQ2!mLw7Zr4pT';

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        // Isolation du compteur de limitation des inscriptions entre les tests.
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['fr'];
        yield 'en' => ['en'];
        yield 'nl' => ['nl'];
        yield 'ro' => ['ro'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function zonesProtegees(): iterable
    {
        foreach (AppLocale::values() as $langue) {
            yield "$langue /mon-compte" => [$langue, '/mon-compte'];
            yield "$langue /mon-compte/commandes" => [$langue, '/mon-compte/commandes'];
            yield "$langue /commande/validation" => [$langue, '/commande/validation'];
            yield "$langue /paiement/simulation" => [$langue, '/paiement/simulation/0192f4e0-7a3b-7cde-8f12-3456789abcde'];
        }
    }

    #[DataProvider('zonesProtegees')]
    public function testLesZonesProtegeesRedirigentUnAnonymeVersLaConnexionDansLaMemeLangue(string $langue, string $chemin): void
    {
        $client = $this->client();

        $client->request('GET', '/'.$langue.$chemin);

        self::assertResponseRedirects('/'.$langue.'/connexion', 302);
    }

    #[DataProvider('langues')]
    public function testLesZonesProtegeesSontAccessiblesAUnClientConnecteDansChaqueLangue(string $langue): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/'.$langue.'/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$langue.'"]');
    }

    /**
     * @return iterable<string, array{string, string, string, string}> [langue, prénom vide, e-mail invalide, e-mail déjà pris]
     */
    public static function erreursInscription(): iterable
    {
        yield 'en' => ['en', 'The first name is required.', 'The email address is not valid.', 'An account already exists with this email address.'];
        yield 'nl' => ['nl', 'De voornaam is verplicht.', 'Het e-mailadres is niet geldig.', 'Er bestaat al een account met dit e-mailadres.'];
        // Textes roumains validés par l'utilisateur le 2026-12-09 (étape 16).
        yield 'ro' => ['ro', 'Prenumele este obligatoriu.', 'Adresa de e-mail nu este validă.', 'Există deja un cont cu această adresă de e-mail.'];
    }

    #[DataProvider('erreursInscription')]
    public function testLesErreursDInscriptionSontTraduites(string $langue, string $prenomVide, string $emailInvalide, string $emailPris): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'pris@example.com']);

        foreach ([
            [['registration[firstName]' => ''], $prenomVide],
            [['registration[email]' => 'pas-un-email'], $emailInvalide],
            [['registration[email]' => 'pris@example.com'], $emailPris],
        ] as [$surcharge, $attendu]) {
            $crawler = $client->request('GET', '/'.$langue.'/inscription');
            $formulaire = $crawler->filter('form[name="registration"]')->form($surcharge + [
                'registration[firstName]' => 'Camille',
                'registration[lastName]' => 'Durand',
                'registration[email]' => 'camille@example.com',
                'registration[plainPassword][first]' => self::MOT_DE_PASSE,
                'registration[plainPassword][second]' => self::MOT_DE_PASSE,
            ]);
            $formulaire->disableValidation();
            $client->submit($formulaire);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('body', $attendu);
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}> [langue, erreur adresse, erreur ville, flash commande, flash paiement]
     */
    public static function parcoursDeCommande(): iterable
    {
        yield 'en' => ['en', 'The address is required.', 'The town or city is required.', 'has been recorded', 'Payment accepted'];
        yield 'nl' => ['nl', 'Het adres is verplicht.', 'De plaats is verplicht.', 'is geregistreerd', 'Betaling geaccepteerd'];
        yield 'ro' => ['ro', 'Adresa este obligatorie.', 'Localitatea este obligatorie.', 'a fost înregistrată', 'Plată acceptată'];
    }

    #[DataProvider('parcoursDeCommande')]
    public function testParcoursComplet(string $langue, string $erreurAdresse, string $erreurVille, string $flashCommande, string $flashPaiement): void
    {
        $client = $this->client();
        $utilisateur = UserFactory::createOne(['firstName' => 'Julien', 'lastName' => 'Martin']);
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 5]);
        $client->loginUser($utilisateur);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        // 1. Soumission invalide : erreurs traduites, aucune commande.
        $crawler = $client->request('GET', '/'.$langue.'/commande/validation');
        self::assertResponseIsSuccessful();
        $client->submit($this->formulaireDeCommande($crawler, ['checkout[street]' => '', 'checkout[city]' => '']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', $erreurAdresse);
        self::assertSelectorTextContains('body', $erreurVille);
        self::assertSame(0, $this->em()->getRepository(Order::class)->count([]));

        // 2. Soumission valide : commande créée dans la langue de l'URL, flash traduit sur la page de paiement.
        $crawler = $client->request('GET', '/'.$langue.'/commande/validation');
        $client->submit($this->formulaireDeCommande($crawler));
        $commande = $this->em()->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande);
        self::assertSame($langue, $commande->getLocale()->value);
        $id = $commande->getId()->toRfc4122();
        self::assertResponseRedirects('/'.$langue.'/paiement/simulation/'.$id, 302);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$langue.'"]');
        self::assertSelectorTextContains('.flash-success', $flashCommande);
        self::assertSelectorTextContains('.flash-success', $commande->getReference());
        self::assertSelectorTextContains('body', $this->texte($langue, 'strong'));

        // 3. Paiement simulé réussi : retour sur le détail de la commande, flash traduit.
        $client->request('POST', \sprintf('/%s/paiement/simulation/%s/succes', $langue, $id), ['_token' => 'csrf-token']);
        self::assertResponseRedirects('/'.$langue.'/mon-compte/commandes/'.$id, 302);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-success', $flashPaiement);
        $this->em()->clear();
        self::assertSame(OrderStatus::Paid, $this->em()->getRepository(Order::class)->find($commande->getId())->getStatus());
    }

    /**
     * @param array<string, string> $valeurs
     */
    private function formulaireDeCommande(Crawler $crawler, array $valeurs = []): Form
    {
        $formulaire = $crawler->filter('form[name="checkout"]')->form();
        $formulaire->disableValidation();
        $formulaire->setValues($valeurs + [
            'checkout[fullName]' => 'Julien Martin',
            'checkout[street]' => '12 rue des Lilas',
            'checkout[postalCode]' => '69003',
            'checkout[city]' => 'Lyon',
            'checkout[countryCode]' => 'FR',
        ]);

        return $formulaire;
    }

    private function texte(string $langue, string $cle): string
    {
        return ['en' => ['strong' => 'Simulation — no real payment.'], 'nl' => ['strong' => 'Simulatie — geen echte betaling.'], 'ro' => ['strong' => 'Simulare — nicio plată reală.']][$langue][$cle];
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
