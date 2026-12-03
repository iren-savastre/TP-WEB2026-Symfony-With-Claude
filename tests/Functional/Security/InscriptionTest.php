<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class InscriptionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Xk9#vQ2!mLw7Zr4pT';

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        // Isolation du compteur de limitation entre les tests.
        $limiteur = self::getContainer()->get('cache.rate_limiter');
        \assert($limiteur instanceof AdapterInterface);
        $limiteur->clear();

        return $client;
    }

    public function testOnziemeSoumissionDansLHeureEstRefuseeEn429(): void
    {
        $client = $this->client();

        for ($i = 1; $i <= 10; ++$i) {
            $this->soumettre($client, ['registration[email]' => 'pas-un-email']);
            self::assertResponseStatusCodeSame(422);
        }

        $this->soumettre($client, ['registration[email]' => 'camille@example.com']);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSelectorTextContains('[role="alert"]', "trop de tentatives d'inscription");
        self::assertNull($this->trouver('camille@example.com'), 'Aucun compte ne doit être créé.');
    }

    public function testSimpleAffichageDuFormulaireNeConsommePasLaLimite(): void
    {
        $client = $this->client();

        for ($i = 1; $i <= 12; ++$i) {
            $client->request('GET', '/inscription');
            self::assertResponseIsSuccessful();
        }
    }

    /**
     * @param array<string, string> $surcharge
     */
    private function soumettre(KernelBrowser $client, array $surcharge = []): void
    {
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', $surcharge + [
            'registration[firstName]' => 'Camille',
            'registration[lastName]' => 'Durand',
            'registration[email]' => 'camille@example.com',
            'registration[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);
    }

    private function trouver(string $email): ?User
    {
        return self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
    }

    public function testInscriptionValideCreeLUtilisateurEtLeConnecte(): void
    {
        $client = $this->client();

        $this->soumettre($client);

        self::assertResponseRedirects('/');
        $utilisateur = $this->trouver('camille@example.com');
        self::assertNotNull($utilisateur, 'Le compte doit être créé.');
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles());
        self::assertNotSame(self::MOT_DE_PASSE, $utilisateur->getPassword(), 'Le mot de passe doit être haché.');
        self::assertTrue(
            self::getContainer()->get('security.user_password_hasher')->isPasswordValid($utilisateur, self::MOT_DE_PASSE),
        );

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Bienvenue chez Maison Anche & Ivoire, Camille !');
        $client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful('Connexion automatique attendue.');
    }

    public function testEmailDejaPrisEstRefuse(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'camille@example.com']);

        $this->soumettre($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertSame(1, self::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testEmailDejaPrisAvecCasseDifferenteEstRefuse(): void
    {
        $client = $this->client();
        UserFactory::createOne(['email' => 'camille@example.com']);

        $this->soumettre($client, ['registration[email]' => 'Camille@Example.COM']);

        self::assertResponseStatusCodeSame(422, 'Un doublon à la casse près doit être refusé.');
        self::assertSame(1, self::getContainer()->get(UserRepository::class)->count([]));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function inscriptionsInvalides(): iterable
    {
        yield 'email invalide' => [['registration[email]' => 'pas-un-email'], "L'adresse e-mail n'est pas valide."];
        yield 'mot de passe trop court' => [[
            'registration[plainPassword][first]' => 'Court1!',
            'registration[plainPassword][second]' => 'Court1!',
        ], 'au moins 12 caractères'];
        yield 'confirmation différente' => [[
            'registration[plainPassword][second]' => 'Autre-mot-de-passe-1!',
        ], 'Les deux mots de passe ne correspondent pas.'];
        yield 'prénom vide' => [['registration[firstName]' => ''], 'Le prénom est obligatoire.'];
        yield 'email vide' => [['registration[email]' => ''], "L'adresse e-mail est obligatoire."];
        yield 'mot de passe vide' => [[
            'registration[plainPassword][first]' => '',
            'registration[plainPassword][second]' => '',
        ], 'Le mot de passe est obligatoire.'];
        yield 'nom vide' => [['registration[lastName]' => ''], 'Le nom est obligatoire.'];
    }

    /**
     * @param array<string, string> $surcharge
     */
    #[DataProvider('inscriptionsInvalides')]
    public function testInscriptionInvalideEstRefusee(array $surcharge, string $message): void
    {
        $client = $this->client();

        $this->soumettre($client, $surcharge);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', $message);
        self::assertSame(0, self::getContainer()->get(UserRepository::class)->count([]), 'Aucun compte ne doit être créé.');
    }

    public function testChampRolesInjecteEstIgnore(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/inscription');
        $formulaire = $crawler->selectButton('Créer mon compte')->form([
            'registration[firstName]' => 'Pirate',
            'registration[lastName]' => 'Admin',
            'registration[email]' => 'pirate@example.com',
            'registration[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['registration']['roles'] = ['ROLE_ADMIN'];
        $valeurs['roles'] = ['ROLE_ADMIN'];

        $client->request('POST', '/inscription', $valeurs);

        $utilisateur = $this->trouver('pirate@example.com');
        if (null !== $utilisateur) {
            self::assertSame(['ROLE_USER'], $utilisateur->getRoles(), 'Aucun rôle ne doit venir de la requête.');
        } else {
            self::assertResponseStatusCodeSame(422);
        }
    }
}
