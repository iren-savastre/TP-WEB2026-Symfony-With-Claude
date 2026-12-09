<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office : commandes en lecture seule, transitions ship / cancel / refund via le workflow.
 */
final class AdminCommandesTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function admin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function commande(OrderStatus $statut): Order
    {
        $produit = $this->creerProduit(['name' => 'Piano droit Yamaha U1', 'priceInCents' => 250000]);

        return OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 2]],
        ]);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) self::getContainer()->get(Connection::class)
            ->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function urlDetail(Order $commande): string
    {
        return '/admin/order/'.$commande->getId()->toRfc4122();
    }

    /** Soumet le formulaire d'action rendu par EasyAdmin (jeton CSRF inclus dans l'URL). */
    private function declencher(KernelBrowser $client, Order $commande, string $action): void
    {
        $crawler = $client->request('GET', $this->urlDetail($commande));
        $formulaire = $crawler->filter(\sprintf('form[action*="/%s"]', $action));
        self::assertCount(1, $formulaire, "L'action « $action » doit être proposée.");

        $client->request('POST', (string) $formulaire->attr('action'));
    }

    /**
     * Après le POST de l'action : un seul e-mail mis en file (ADR 0011), au client, en français (langue de la
     * commande). L'e-mail journalisé par le mailer est la copie rendue avant la mise en file.
     */
    private function assertUnSeulEmailAuClient(Order $commande, string $objet, string $extraitHtml): void
    {
        self::assertQueuedEmailCount(1, null, 'Un seul e-mail de suivi par action.');
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', $commande->getCustomerEmail());
        self::assertEmailHeaderSame($email, 'Subject', $objet);
        self::assertEmailHtmlBodyContains($email, '<strong>'.$commande->getReference().'</strong>');
        self::assertEmailHtmlBodyContains($email, $extraitHtml);
    }

    private function jeton(string $url): string
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return (string) $query['_token'];
    }

    public function testAnonymeEtClientNAccedentPasAuxCommandes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/order');
        self::assertResponseRedirects('/fr/connexion', 302);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/order');
        self::assertResponseStatusCodeSame(403);
    }

    public function testListeEtDetailPourAdministrateur(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorTextContains('body', 'Payée');

        $client->request('GET', $this->urlDetail($commande));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Piano droit Yamaha U1');
        self::assertSelectorTextContains('body', 'Julien Martin');
        self::assertSelectorTextContains('body', '69003 Lyon');
    }

    public function testFiltreParStatut(): void
    {
        $client = $this->admin();
        $payee = $this->commande(OrderStatus::Paid);
        $annulee = $this->commande(OrderStatus::Cancelled);

        $client->request('GET', '/admin/order', ['filters' => ['status' => ['comparison' => '=', 'value' => 'cancelled']]]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $annulee->getReference());
        self::assertSelectorTextNotContains('body', $payee->getReference());
    }

    public function testAucuneEditionNiCreationNiSuppression(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        foreach ([
            ['GET', '/admin/order/new'],
            ['GET', $this->urlDetail($commande).'/edit'],
            ['POST', $this->urlDetail($commande).'/delete'],
            ['POST', '/admin/order/batch-delete'],
        ] as [$methode, $url]) {
            $client->request($methode, $url);
            self::assertGreaterThanOrEqual(400, $client->getResponse()->getStatusCode(), $url);
            self::assertSame('paid', $this->statutEnBase($commande), $url);
        }
    }

    public function testExpedierUneCommandePayee(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        $crawler = $client->request('GET', $this->urlDetail($commande));
        self::assertCount(0, $crawler->filter('form[action*="/annuler"]'), 'Annuler est impossible depuis « payée ».');
        self::assertCount(1, $crawler->filter('form[action*="/rembourser"]'));

        $this->declencher($client, $commande, 'expedier');

        self::assertResponseRedirects($this->urlDetail($commande));
        self::assertSame('shipped', $this->statutEnBase($commande));
        $this->assertUnSeulEmailAuClient($commande, 'Votre commande '.$commande->getReference().' a été expédiée', 'Piano droit Yamaha U1');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'expédiée');
    }

    public function testAnnulerUneCommandeEnAttenteDePaiement(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::PendingPayment);

        $crawler = $client->request('GET', $this->urlDetail($commande));
        self::assertCount(0, $crawler->filter('form[action*="/expedier"]'));
        self::assertCount(0, $crawler->filter('form[action*="/rembourser"]'));

        $this->declencher($client, $commande, 'annuler');

        self::assertSame('cancelled', $this->statutEnBase($commande));
        $this->assertUnSeulEmailAuClient($commande, 'Annulation de votre commande '.$commande->getReference(), "L&#039;annulation a été effectuée par notre boutique.");
    }

    public function testRembourserUneCommandeExpediee(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Shipped);

        $this->declencher($client, $commande, 'rembourser');

        self::assertSame('refunded', $this->statutEnBase($commande));
        $this->assertUnSeulEmailAuClient($commande, 'Remboursement de votre commande '.$commande->getReference(), "Montant remboursé : 5\u{202F}000,00\u{00A0}€");
    }

    public function testAucuneActionSurUneCommandeTerminee(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Refunded);

        $crawler = $client->request('GET', $this->urlDetail($commande));

        foreach (['expedier', 'annuler', 'rembourser'] as $action) {
            self::assertCount(0, $crawler->filter(\sprintf('form[action*="/%s"]', $action)), $action);
        }
    }

    public function testTransitionImpossibleForceeEstRefuseeAvecMessage(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        // Jeton valide obtenu depuis une autre action, rejoué sur une transition impossible depuis « payée ».
        $crawler = $client->request('GET', $this->urlDetail($commande));
        $jeton = $this->jeton((string) $crawler->filter('form[action*="/rembourser"]')->attr('action'));

        $client->request('POST', $this->urlDetail($commande).'/annuler?_token='.$jeton);

        self::assertResponseRedirects($this->urlDetail($commande));
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertQueuedEmailCount(0, null, 'Transition refusée : aucun e-mail.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Action refusée');
    }

    public function testJetonInvalideOuAbsentEstRefuse(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('POST', $this->urlDetail($commande).'/expedier?_token=invalide');
        self::assertResponseRedirects($this->urlDetail($commande));
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertQueuedEmailCount(0, null, 'Jeton invalide : aucun e-mail.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');

        $client->request('POST', $this->urlDetail($commande).'/expedier');
        self::assertSame('paid', $this->statutEnBase($commande));
    }

    public function testLActionDeTransitionExigeLePost(): void
    {
        $client = $this->admin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', $this->urlDetail($commande).'/expedier');

        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertResponseStatusCodeSame(405);
    }

    public function testUnClientNePeutPasDeclencherDeTransition(): void
    {
        $client = static::createClient();
        $commande = $this->commande(OrderStatus::Paid);
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', $this->urlDetail($commande).'/expedier?_token=x');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('paid', $this->statutEnBase($commande));
    }
}
