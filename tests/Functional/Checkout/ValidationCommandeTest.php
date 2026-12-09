<?php

declare(strict_types=1);

namespace App\Tests\Functional\Checkout;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * CSRF stateless : l'en-tête Origin doit correspondre à l'hôte (voir tests de connexion).
 */
final class ValidationCommandeTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @return array{KernelBrowser, User, Product}
     */
    private function clientConnecteAvecPanier(int $prix = 129900, int $quantite = 1, int $stock = 5): array
    {
        $client = $this->client();
        $utilisateur = UserFactory::createOne(['email' => 'julien@example.com', 'firstName' => 'Julien', 'lastName' => 'Martin']);
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => $prix, 'stock' => $stock]);
        $client->loginUser($utilisateur);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => $quantite]);

        return [$client, $utilisateur, $produit];
    }

    /**
     * @param array<string, string> $valeurs
     *
     * @return array<string, mixed> valeurs du formulaire, jeton CSRF compris
     */
    private function valeursDuFormulaire(KernelBrowser $client, array $valeurs = []): array
    {
        $crawler = $client->request('GET', '/fr/commande/validation');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->selectButton('Valider ma commande')->form();
        $formulaire->disableValidation();
        $formulaire->setValues($valeurs + [
            'checkout[fullName]' => 'Julien Martin',
            'checkout[street]' => '12 rue des Lilas',
            'checkout[postalCode]' => '69003',
            'checkout[city]' => 'Lyon',
            'checkout[countryCode]' => 'FR',
        ]);

        return $formulaire->getPhpValues();
    }

    private function nombreDeCommandes(?OrderStatus $statut = null): int
    {
        return $this->em()->getRepository(Order::class)->count(null === $statut ? [] : ['status' => $statut]);
    }

    public function testAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = $this->client();

        $client->request('GET', '/fr/commande/validation');

        self::assertResponseRedirects('/fr/connexion', 302);
    }

    public function testConnecteUniquementParRememberMeDoitSeReconnecter(): void
    {
        $client = $this->client();
        $utilisateur = UserFactory::createOne();

        $fabrique = self::getContainer()->get('session.factory');
        $session = $fabrique->createSession();
        $session->start();
        $session->set('_security_main', serialize(new RememberMeToken($utilisateur, 'main')));
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful('Le remember_me suffit pour consulter son compte (ROLE_USER).');

        $client->request('GET', '/fr/commande/validation');
        self::assertResponseRedirects('/fr/connexion', 302, 'Le passage de commande exige IS_AUTHENTICATED_FULLY.');
    }

    public function testPanierVideRedirigeVersLePanierAvecUnMessage(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/commande/validation');

        self::assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Votre panier est vide');
    }

    public function testLeRecapitulatifAffichePanierTotalEtNomDuClient(): void
    {
        [$client] = $this->clientConnecteAvecPanier(prix: 4999, quantite: 3);

        $client->request('GET', '/fr/commande/validation');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table', 'Clarinette Buffet R13');
        self::assertSelectorTextContains('tfoot .price', '149,97');
        self::assertInputValueSame('checkout[fullName]', 'Julien Martin', 'Sans historique, le nom du client est proposé.');
        self::assertInputValueSame('checkout[expectedTotalInCents]', '14997');
        self::assertSelectorExists('button[type="submit"]');
    }

    public function testLAdresseDeLaDerniereCommandeEstPreRemplie(): void
    {
        [$client, $utilisateur, $produit] = $this->clientConnecteAvecPanier();
        OrderFactory::createOne([
            'user' => $utilisateur,
            'status' => OrderStatus::Shipped,
            'shippingAddress' => OrderFactory::address('Julien M.', '8 place Saint-Lambert', '4000', 'Liège', 'Étage 2', 'BE'),
            'lines' => [[$produit, 1]],
        ]);

        $client->request('GET', '/fr/commande/validation');

        self::assertInputValueSame('checkout[fullName]', 'Julien M.');
        self::assertInputValueSame('checkout[street]', '8 place Saint-Lambert');
        self::assertInputValueSame('checkout[streetComplement]', 'Étage 2');
        self::assertInputValueSame('checkout[city]', 'Liège');
        self::assertSelectorExists('select[name="checkout[countryCode]"] option[value="BE"][selected]');
    }

    public function testSoumissionInvalideRenvoieUne422SansCreerDeCommande(): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $valeurs = $this->valeursDuFormulaire($client, ['checkout[street]' => '', 'checkout[city]' => '   ']);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "L'adresse est obligatoire.");
        self::assertSelectorTextContains('body', 'La ville est obligatoire.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testJetonCsrfInvalideEstRefuse(): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $valeurs = $this->valeursDuFormulaire($client);
        $valeurs['checkout']['_token'] = 'jeton-falsifie';

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande avec un jeton CSRF invalide.');
    }

    public function testUnPaysNonLivrableEstRefuse(): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $valeurs = $this->valeursDuFormulaire($client, ['checkout[countryCode]' => 'US']);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function paysLivrables(): iterable
    {
        yield 'Belgique' => ['BE'];
        yield 'Luxembourg' => ['LU'];
        yield 'Pays-Bas' => ['NL'];
        yield 'France' => ['FR'];
        yield 'Roumanie' => ['RO'];
    }

    #[DataProvider('paysLivrables')]
    public function testLesPaysDeLivraisonOffertsSontAcceptes(string $pays): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $valeurs = $this->valeursDuFormulaire($client, ['checkout[countryCode]' => $pays]);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertResponseStatusCodeSame(302);
        $commande = $this->em()->getRepository(Order::class)->findOneBy([]);
        self::assertSame($pays, $commande->getShippingAddress()->getCountryCode());
    }

    public function testSoumissionValideCreeLaCommandeEtRedirigeVersSonDetail(): void
    {
        [$client, $utilisateur] = $this->clientConnecteAvecPanier(prix: 4999, quantite: 3, stock: 10);
        $valeurs = $this->valeursDuFormulaire($client);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        $commandes = $this->em()->getRepository(Order::class)->findAll();
        self::assertCount(1, $commandes);
        $commande = $commandes[0];
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(14997, $commande->getTotalInCents());
        self::assertSame($utilisateur->getEmail(), $commande->getCustomerEmail());
        self::assertResponseRedirects('/fr/paiement/simulation/'.$commande->getId()->toRfc4122(), 302);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-success', $commande->getReference());
        self::assertSelectorTextContains('body', 'Simulation');
    }

    /**
     * @return iterable<string, array{string, AppLocale}>
     */
    public static function languesDeCommande(): iterable
    {
        yield 'nl' => ['nl', AppLocale::Nl];
        yield 'en' => ['en', AppLocale::En];
        yield 'fr' => ['fr', AppLocale::Fr];
        yield 'ro' => ['ro', AppLocale::Ro];
    }

    #[DataProvider('languesDeCommande')]
    public function testLaCommandeMemoriseLaLangueDeLUrlDuCheckout(string $langue, AppLocale $attendue): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $crawler = $client->request('GET', '/'.$langue.'/commande/validation');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="checkout"]')->form();
        $formulaire->disableValidation();
        $formulaire->setValues([
            'checkout[fullName]' => 'Julien Martin',
            'checkout[street]' => '12 rue des Lilas',
            'checkout[postalCode]' => '69003',
            'checkout[city]' => 'Lyon',
            'checkout[countryCode]' => 'FR',
        ]);

        $client->request('POST', '/'.$langue.'/commande/validation', $formulaire->getPhpValues());

        $commande = $this->em()->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande);
        self::assertSame($attendue, $commande->getLocale());
        self::assertResponseRedirects('/'.$langue.'/paiement/simulation/'.$commande->getId()->toRfc4122(), 302);
    }

    public function testLeStockEstIntactApresLaValidation(): void
    {
        [$client, , $produit] = $this->clientConnecteAvecPanier(quantite: 2, stock: 5);
        $valeurs = $this->valeursDuFormulaire($client);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        $this->em()->clear();
        self::assertSame(5, $this->em()->find(Product::class, $produit->getId())->getStock());
    }

    public function testDoubleSoumissionNeLaisseQuUneSeuleCommandeEnAttente(): void
    {
        [$client] = $this->clientConnecteAvecPanier();
        $valeurs = $this->valeursDuFormulaire($client);

        $client->request('POST', '/fr/commande/validation', $valeurs);
        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertSame(1, $this->nombreDeCommandes(OrderStatus::PendingPayment), 'Une seule commande en attente de paiement.');
        self::assertSame(1, $this->nombreDeCommandes(OrderStatus::Cancelled), 'La première a été annulée.');
    }

    public function testUnPrixModifieEntreLAffichageEtLaSoumissionRenvoieAuPanier(): void
    {
        [$client, , $produit] = $this->clientConnecteAvecPanier(prix: 10000);
        $valeurs = $this->valeursDuFormulaire($client);
        $this->em()->createQuery('UPDATE '.Product::class.' p SET p.priceInCents = 12000 WHERE p.id = :id')
            ->setParameter('id', $produit->getId(), 'uuid')
            ->execute();

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Le total de votre panier a changé');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testLeBoutonValiderMaCommandeNApparaitQueSiConnecte(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 1000, 'stock' => 5]);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/fr/panier');
        self::assertSelectorNotExists('a[href="/fr/commande/validation"]', 'Anonyme : pas de bouton de validation.');
        self::assertSelectorTextContains('body', 'Connexion requise pour passer commande');

        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);
        $client->request('GET', '/fr/panier');
        self::assertSelectorTextContains('a[href="/fr/commande/validation"]', 'Valider ma commande');
    }
}
