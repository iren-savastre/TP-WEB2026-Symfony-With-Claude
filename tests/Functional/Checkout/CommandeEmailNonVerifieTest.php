<?php

declare(strict_types=1);

namespace App\Tests\Functional\Checkout;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\LiensVerificationEmailTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Checkout et adresse e-mail non vérifiée (ADR 0012 §2) : page 403 avec renvoi du lien, aucune commande ;
 * parcours complet inscription, refus, clic sur le lien, commande acceptée.
 */
final class CommandeEmailNonVerifieTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use LiensVerificationEmailTrait;
    use PanierSessionTrait;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Xk9#vQ2!mLw7Zr4pT';

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    private function nombreDeCommandes(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count([]);
    }

    /**
     * @return array<string, mixed>
     */
    private function valeursDuFormulaire(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', '/fr/commande/validation');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->selectButton('Valider ma commande')->form();
        $formulaire->disableValidation();
        $formulaire->setValues([
            'checkout[fullName]' => 'Nina Nouvelle',
            'checkout[street]' => '12 rue des Lilas',
            'checkout[postalCode]' => '69003',
            'checkout[city]' => 'Lyon',
            'checkout[countryCode]' => 'FR',
        ]);

        return $formulaire->getPhpValues();
    }

    public function testCompteNonVerifiePage403AvecLeBoutonDeRenvoiEtAucuneCommande(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 4999, 'stock' => 5]);
        $client->loginUser(UserFactory::new()->unverified()->create(['email' => 'nouveau@example.com']));
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/fr/commande/validation');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', 'Confirmez votre adresse e-mail');
        self::assertSelectorTextContains('body', 'nouveau@example.com');
        self::assertSelectorExists('form[action="/fr/verification-email/renvoyer"] button[type="submit"]');
        self::assertSelectorNotExists('form[name="checkout"]', 'Pas de formulaire de commande.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testCompteNonVerifiePostDirectEstRefuseSansCommande(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 4999, 'stock' => 5]);
        $client->loginUser(UserFactory::new()->unverified()->create());
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('POST', '/fr/commande/validation', ['checkout' => [
            'fullName' => 'Nina Nouvelle', 'street' => '12 rue des Lilas', 'postalCode' => '69003', 'city' => 'Lyon',
            'countryCode' => 'FR', 'expectedTotalInCents' => '4999',
        ]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande, même en postant directement.');
    }

    public function testCompteVerifieParcoursInchange(): void
    {
        $client = $this->client();
        $produit = $this->creerProduit(['priceInCents' => 4999, 'stock' => 5]);
        $client->loginUser(UserFactory::createOne(['email' => 'julien@example.com']));
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);
        $valeurs = $this->valeursDuFormulaire($client);

        $client->request('POST', '/fr/commande/validation', $valeurs);

        self::assertSame(1, $this->nombreDeCommandes());
        self::assertResponseRedirects();
    }

    public function testParcoursCompletInscriptionRefusLienPuisCommandeAcceptee(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $produit = $this->creerProduit(['priceInCents' => 4999, 'stock' => 5]);

        // 1. Inscription : compte connecté mais non vérifié, e-mail mis en file.
        $client->request('GET', '/fr/inscription');
        $client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Camille',
            'registration[lastName]' => 'Durand',
            'registration[email]' => 'camille@example.com',
            'registration[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);
        self::assertResponseRedirects('/fr');
        $emails = $this->emailsVerificationEnFile();
        self::assertCount(1, $emails);
        $lien = $emails[0]->getContext()['verificationUrl'];
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'camille@example.com');
        $utilisateur = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'camille@example.com']);
        \assert($utilisateur instanceof User);
        self::assertFalse($utilisateur->isEmailVerified());

        // 2. Checkout refusé.
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);
        $client->request('GET', '/fr/commande/validation');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->nombreDeCommandes());

        // 3. Clic sur le lien reçu.
        $client->request('GET', $lien);
        self::assertResponseRedirects('/fr/mon-compte');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Votre adresse e-mail est confirmée');

        // 4. Checkout accepté.
        $valeurs = $this->valeursDuFormulaire($client);
        $client->request('POST', '/fr/commande/validation', $valeurs);
        self::assertSame(1, $this->nombreDeCommandes());
        self::assertResponseRedirects();
    }
}
