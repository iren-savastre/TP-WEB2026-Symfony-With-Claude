<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AccesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testConnexionEtInscriptionAccessiblesEnAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/connexion');
        self::assertResponseStatusCodeSame(200, 'La page de connexion doit être publique.');

        $client->request('GET', '/inscription');
        self::assertResponseStatusCodeSame(200, "La page d'inscription doit être publique.");
    }

    public function testConnexionEtInscriptionRedirigentVersLAccueilSiConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        foreach (['/connexion', '/inscription'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/', 302, "Un utilisateur connecté est renvoyé vers l'accueil : ".$url);
        }
    }

    public function testMonCompteRedirigeVersConnexionEnAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/mon-compte');

        self::assertResponseRedirects('/connexion', 302);
    }

    public function testMonCompteAfficheLEmailPourUnUtilisateur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => 'client@example.com']));

        $client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'client@example.com');
    }

    private function routeAdminExiste(): bool
    {
        $client = static::createClient();
        $client->request('GET', '/admin');
        static::ensureKernelShutdown();

        return 404 !== $client->getResponse()->getStatusCode();
    }

    public function testAdminRedirigeVersConnexionEnAnonyme(): void
    {
        if (!$this->routeAdminExiste()) {
            self::markTestSkipped("La route /admin n'existe pas avant l'étape 11 (EasyAdmin) : l'access_control ne peut pas être exercé.");
        }

        $client = static::createClient();

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion', 302);
    }

    public function testAdminInterditAuRoleUser(): void
    {
        if (!$this->routeAdminExiste()) {
            self::markTestSkipped("La route /admin n'existe pas avant l'étape 11 (EasyAdmin) : l'access_control ne peut pas être exercé.");
        }

        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403, 'ROLE_USER ne doit pas accéder à /admin.');
    }

    public function testAdministrateurAccedeAMonCompteParHierarchieDeRoles(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful('ROLE_ADMIN inclut ROLE_USER.');
    }

    public function testCataloguePublicEnAnonymeAvecLiensConnexionEtInscription(): void
    {
        $client = static::createClient();

        foreach (['/', '/catalogue'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorExists('nav a[href="/connexion"]');
            self::assertSelectorExists('nav a[href="/inscription"]');
            self::assertSelectorNotExists('nav a[href="/mon-compte"]');
            self::assertSelectorNotExists('.logout-form');
        }
    }

    public function testEnTeteAfficheMonCompteEtDeconnexionSiConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="/mon-compte"]');
        self::assertSelectorTextContains('.logout-form button', 'Déconnexion');
        self::assertSelectorNotExists('nav a[href="/connexion"]');
        self::assertSelectorNotExists('nav a[href="/inscription"]');
    }
}
