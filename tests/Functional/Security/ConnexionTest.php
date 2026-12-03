<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * CSRF stateless : le formulaire contient le jeton littéral « csrf-token » ;
 * il est accepté si l'en-tête Origin correspond à l'hôte (sans JavaScript, pas de cookie).
 */
final class ConnexionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function client(bool $origineValide = true): KernelBrowser
    {
        $client = static::createClient();
        // Isolation du compteur de limitation entre les tests.
        $limiteur = self::getContainer()->get('cache.rate_limiter');
        \assert($limiteur instanceof AdapterInterface);
        $limiteur->clear();

        if ($origineValide) {
            $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        }

        return $client;
    }

    private function soumettre(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['email' => $email, 'password' => $motDePasse]);
    }

    public function testConnexionReussieRedirigeVersLAccueilEtOuvreLaSession(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $this->soumettre($client, 'marie@example.com', 'un-mot-de-passe-solide');

        self::assertResponseRedirects('/', 302);
        $client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful('La session doit être authentifiée.');
    }

    public function testMauvaisMotDePasseAfficheUnMessageFrancais(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $this->soumettre($client, 'marie@example.com', 'mauvais');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
    }

    public function testEmailInconnuAfficheLeMemeMessage(): void
    {
        $client = $this->client();

        $this->soumettre($client, 'inconnu@example.com', 'nimporte-quoi-123');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
    }

    public function testJetonCsrfInvalideEstRefuse(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $client->request('POST', '/connexion', [
            'email' => 'marie@example.com',
            'password' => 'un-mot-de-passe-solide',
            '_csrf_token' => 'faux',
        ]);

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorExists('[role="alert"]');
        $client->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion', null, 'Aucune session ne doit être ouverte.');
    }

    public function testConnexionSansOrigineNiCookieEstRefusee(): void
    {
        $client = $this->client(false);
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        // Le Referer posé par le navigateur de test compte comme preuve d'origine : on poste donc directement.
        $client->request('POST', '/connexion', [
            'email' => 'marie@example.com',
            'password' => 'un-mot-de-passe-solide',
            '_csrf_token' => 'csrf-token',
        ]);

        $client->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion', null, "Sans preuve d'origine, le jeton stateless doit être refusé.");
    }

    public function testSixiemeTentativeEchoueeEstBloqueeParLaLimitation(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre($client, 'marie@example.com', 'mauvais'.$i);
            $client->followRedirect();
            self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
        }

        // Même avec le bon mot de passe, la 6e tentative est bloquée.
        $this->soumettre($client, 'marie@example.com', 'un-mot-de-passe-solide');
        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives');
        $client->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion', null, 'Le compte ne doit pas être ouvert malgré le bon mot de passe.');
    }

    public function testDeconnexionPostAvecJetonValideVideLaSession(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/catalogue');
        self::assertSelectorExists('.logout-form');

        $client->submitForm('Déconnexion');

        self::assertResponseRedirects('/');
        $client->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion', 302, 'La session doit être vidée.');
    }

    public function testDeconnexionEnGetEstRefuseeEn405(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
        $client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful("L'utilisateur doit rester connecté.");
    }

    public function testDeconnexionSansJetonEstRefusee(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/deconnexion');

        self::assertResponseStatusCodeSame(403, 'Une déconnexion sans jeton valide doit être refusée.');
        $client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful("L'utilisateur doit rester connecté.");
    }
}
