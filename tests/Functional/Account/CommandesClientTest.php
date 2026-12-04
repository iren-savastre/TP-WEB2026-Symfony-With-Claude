<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CommandesClientTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    /**
     * @param array<string, mixed> $attributs
     */
    private function commande(User $client, OrderStatus $statut, array $attributs = []): Order
    {
        return OrderFactory::createOne($attributs + [
            'user' => $client,
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon', 'Bâtiment B'),
            'lines' => [[$this->creerProduit(['name' => 'Clarinette '.uniqid(), 'priceInCents' => 129900]), 1]],
        ]);
    }

    public function testListeDesCommandesRedirigeVersLaConnexionEnAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/mon-compte/commandes');

        self::assertResponseRedirects('/connexion', 302);
    }

    public function testLHistoriqueExigeUneAuthentificationCompleteEtPasSeulementRememberMe(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $commande = $this->commande($utilisateur, OrderStatus::Paid);

        $fabrique = self::getContainer()->get('session.factory');
        \assert($fabrique instanceof SessionFactoryInterface);
        $session = $fabrique->createSession();
        $session->start();
        $session->set('_security_main', serialize(new RememberMeToken($utilisateur, 'main')));
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful('Le remember_me suffit pour le tableau de bord.');

        foreach (['/mon-compte/commandes', '/mon-compte/commandes/'.$commande->getId()->toRfc4122()] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/connexion', 302, 'Reconnexion exigée : '.$url);
        }
    }

    public function testListeVideInviteAParcourirLeCatalogue(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/mon-compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', "Vous n'avez pas encore passé de commande");
        self::assertSelectorNotExists('.cart-table');
    }

    public function testLaListeNeContientQueLesCommandesDuClientDuPlusRecentAuPlusAncien(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $ancienne = $this->commande($moi, OrderStatus::Shipped, ['createdAt' => new \DateTimeImmutable('2026-01-10 10:00:00')]);
        $recente = $this->commande($moi, OrderStatus::PendingPayment, ['createdAt' => new \DateTimeImmutable('2026-03-10 10:00:00')]);
        $dUnAutre = $this->commande($autre, OrderStatus::Paid);
        $panier = $this->commande($moi, OrderStatus::Cart);
        $client->loginUser($moi);

        $crawler = $client->request('GET', '/mon-compte/commandes');

        self::assertResponseIsSuccessful();
        $references = $crawler->filter('tbody tr td:first-child a')->each(static fn ($n): string => $n->text());
        self::assertSame([$recente->getReference(), $ancienne->getReference()], $references);
        self::assertSelectorTextNotContains('body', $dUnAutre->getReference());
        self::assertSelectorTextNotContains('body', $panier->getReference());
        self::assertSelectorTextContains('tbody', '299,00');
        self::assertSelectorTextContains('tbody', 'En attente de paiement');
    }

    public function testLeProprietaireVoitLeDetailAvecLeSnapshot(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $commande = $this->commande($moi, OrderStatus::Paid);
        $client->loginUser($moi);

        $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $commande->getReference());
        self::assertSelectorTextContains('body', 'Payée');
        self::assertSelectorTextContains('body', 'Bâtiment B');
        self::assertSelectorTextContains('body', 'France');
        self::assertSelectorTextContains('.cart-table', $commande->getItems()->first()->getProductName());
        self::assertSelectorTextContains('tfoot .price', '299,00');
    }

    public function testUnAutreClientObtientUne404(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), OrderStatus::Paid);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, "L'existence de la commande d'un autre client ne doit pas être révélée.");
    }

    public function testUnAdministrateurVoitLeDetailDeToutesLesCommandes(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), OrderStatus::Paid);
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testUnAnonymeEstRedirigeVersLaConnexionPourUnDetail(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), OrderStatus::Paid);

        $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/connexion', 302);
    }

    public function testUnUuidInconnuObtientUne404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/mon-compte/commandes/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnIdentifiantQuiNEstPasUnUuidV7ObtientUne404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        foreach (['123', 'abc', Uuid::v4()->toRfc4122()] as $id) {
            $client->request('GET', '/mon-compte/commandes/'.$id);
            self::assertResponseStatusCodeSame(404, 'Identifiant refusé : '.$id);
        }
    }

    public function testMonCompteContientLeLienVersMesCommandes(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/mon-compte/commandes"]');
    }
}
