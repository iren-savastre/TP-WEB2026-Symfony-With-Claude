<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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
        $limiteur->clear();

        if ($origineValide) {
            $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        }

        return $client;
    }

    private function soumettre(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $client->request('GET', '/fr/connexion');
        $client->submitForm('Se connecter', ['email' => $email, 'password' => $motDePasse]);
    }

    public function testConnexionReussieRedirigeVersLAccueilEtOuvreLaSession(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $this->soumettre($client, 'marie@example.com', 'un-mot-de-passe-solide');

        self::assertResponseRedirects('/fr', 302);
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful('La session doit être authentifiée.');
    }

    public function testMauvaisMotDePasseAfficheUnMessageFrancais(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $this->soumettre($client, 'marie@example.com', 'mauvais');

        self::assertResponseRedirects('/fr/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
    }

    public function testEmailInconnuAfficheLeMemeMessage(): void
    {
        $client = $this->client();

        $this->soumettre($client, 'inconnu@example.com', 'nimporte-quoi-123');

        self::assertResponseRedirects('/fr/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
    }

    public function testJetonCsrfInvalideEstRefuse(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        $client->request('POST', '/fr/connexion', [
            'email' => 'marie@example.com',
            'password' => 'un-mot-de-passe-solide',
            '_csrf_token' => 'faux',
        ]);

        self::assertResponseRedirects('/fr/connexion');
        $client->followRedirect();
        self::assertSelectorExists('[role="alert"]');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', null, 'Aucune session ne doit être ouverte.');
    }

    public function testConnexionSansOrigineNiCookieEstRefusee(): void
    {
        $client = $this->client(false);
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);

        // Le Referer posé par le navigateur de test compte comme preuve d'origine : on poste donc directement.
        $client->request('POST', '/fr/connexion', [
            'email' => 'marie@example.com',
            'password' => 'un-mot-de-passe-solide',
            '_csrf_token' => 'csrf-token',
        ]);

        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', null, "Sans preuve d'origine, le jeton stateless doit être refusé.");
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
        self::assertResponseRedirects('/fr/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', null, 'Le compte ne doit pas être ouvert malgré le bon mot de passe.');
    }

    /**
     * Audit de sécurité de l'étape 17, M1 (b) : la session ne contient que l'empreinte crc32c du hash, et
     * ContextListener la compare au hash relu en base à chaque requête (la session survit tant qu'il ne change pas).
     */
    public function testLaSessionNeContientPasLeHashEtSurvitAuxRequetesSuivantes(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);
        $this->soumettre($client, 'marie@example.com', 'un-mot-de-passe-solide');
        self::assertResponseRedirects('/fr', 302);

        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful('Toujours connecté à la requête suivante (empreinte égale à celle du hash en base).');

        $jeton = $client->getRequest()->getSession()->get('_security_main');
        self::assertIsString($jeton, 'Précondition : jeton sérialisé en session.');
        self::assertStringContainsString('marie@example.com', $jeton);
        self::assertStringNotContainsString('$2y$', $jeton, 'Aucun hash bcrypt en session.');
    }

    public function testChangerLeMotDePasseEnBaseFermeLesSessionsOuvertes(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'marie@example.com', 'plainPassword' => 'un-mot-de-passe-solide']);
        $this->soumettre($client, 'marie@example.com', 'un-mot-de-passe-solide');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful();

        $hasheur = self::getContainer()->get(UserPasswordHasherInterface::class);
        $nouveauHash = $hasheur->hashPassword(new User(), 'un-autre-mot-de-passe');
        self::getContainer()->get(Connection::class)
            ->executeStatement('UPDATE `user` SET password = ? WHERE email = ?', [$nouveauHash, 'marie@example.com']);

        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', null, 'Empreinte différente de celle du nouveau hash : session fermée.');
    }

    public function testDeconnexionPostAvecJetonValideVideLaSession(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/fr/catalogue');
        self::assertSelectorExists('.logout-form');

        $client->submitForm('Déconnexion');

        self::assertResponseRedirects('/fr');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', 302, 'La session doit être vidée.');
    }

    public function testDeconnexionEnGetEstRefuseeEn405(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/deconnexion');

        self::assertResponseStatusCodeSame(405);
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful("L'utilisateur doit rester connecté.");
    }

    public function testDeconnexionSansJetonEstRefusee(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/fr/deconnexion');

        self::assertResponseStatusCodeSame(403, 'Une déconnexion sans jeton valide doit être refusée.');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseIsSuccessful("L'utilisateur doit rester connecté.");
    }
}
