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

        $client->request('GET', '/fr/connexion');
        self::assertResponseStatusCodeSame(200, 'La page de connexion doit être publique.');

        $client->request('GET', '/fr/inscription');
        self::assertResponseStatusCodeSame(200, "La page d'inscription doit être publique.");
    }

    public function testConnexionEtInscriptionRedirigentVersLAccueilSiConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        foreach (['/fr/connexion', '/fr/inscription'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/fr', 302, "Un utilisateur connecté est renvoyé vers l'accueil : ".$url);
        }
    }

    public function testMonCompteRedirigeVersConnexionEnAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/mon-compte');

        self::assertResponseRedirects('/fr/connexion', 302);
    }

    public function testMonCompteAfficheLEmailPourUnUtilisateur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => 'client@example.com']));

        $client->request('GET', '/fr/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'client@example.com');
    }

    public function testAdminRedirigeVersConnexionEnAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/fr/connexion', 302);
    }

    public function testAdminInterditAuRoleUser(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403, 'ROLE_USER ne doit pas accéder à /admin.');
    }

    public function testAdministrateurAccedeAMonCompteParHierarchieDeRoles(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/fr/mon-compte');

        self::assertResponseIsSuccessful('ROLE_ADMIN inclut ROLE_USER.');
    }

    public function testCataloguePublicEnAnonymeAvecLiensConnexionEtInscription(): void
    {
        $client = static::createClient();

        foreach (['/fr', '/fr/catalogue'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorExists('nav a[href="/fr/connexion"]');
            self::assertSelectorExists('nav a[href="/fr/inscription"]');
            self::assertSelectorNotExists('nav a[href="/fr/mon-compte"]');
            self::assertSelectorNotExists('.logout-form');
        }
    }

    public function testEnTeteAfficheMonCompteEtDeconnexionSiConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="/fr/mon-compte"]');
        self::assertSelectorTextContains('.logout-form button', 'Déconnexion');
        self::assertSelectorNotExists('nav a[href="/fr/connexion"]');
        self::assertSelectorNotExists('nav a[href="/fr/inscription"]');
    }
}
