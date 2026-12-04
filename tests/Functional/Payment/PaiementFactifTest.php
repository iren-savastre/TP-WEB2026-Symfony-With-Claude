<?php

declare(strict_types=1);

namespace App\Tests\Functional\Payment;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Passerelle bancaire simulée : accès, issues (succès, échec, abandon), CSRF, rupture, double confirmation.
 * CSRF stateless : l'en-tête Origin doit correspondre à l'hôte, le jeton littéral est « csrf-token ».
 */
final class PaiementFactifTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    private function client(bool $avecOrigine = true): KernelBrowser
    {
        $client = static::createClient();
        if ($avecOrigine) {
            $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        }

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function emailsEnFile(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        return \count(array_filter(
            $transport->getSent(),
            static fn ($enveloppe): bool => $enveloppe->getMessage() instanceof SendEmailMessage,
        ));
    }

    /**
     * Client connecté, commande en attente de paiement et panier correspondant en session.
     *
     * @return array{KernelBrowser, User, Order, Product}
     */
    private function scenario(OrderStatus $statut = OrderStatus::PendingPayment, int $stock = 5, int $quantite = 2, bool $avecOrigine = true): array
    {
        $client = $this->client($avecOrigine);
        $utilisateur = UserFactory::createOne(['email' => 'julien@example.com', 'firstName' => 'Julien', 'lastName' => 'Martin']);
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => $stock]);
        $commande = OrderFactory::createOne([
            'user' => $utilisateur,
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, $quantite]],
        ]);
        $client->loginUser($utilisateur);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => $quantite]);

        return [$client, $utilisateur, $commande, $produit];
    }

    private function poster(KernelBrowser $client, Order $commande, string $issue, string $jeton = 'csrf-token'): void
    {
        $client->request('POST', \sprintf('/paiement/simulation/%s/%s', $commande->getId()->toRfc4122(), $issue), ['_token' => $jeton]);
    }

    // --- Accès ---

    public function testAnonymeEstRedirigeVersLaConnexionEnGetEtEnPost(): void
    {
        $client = $this->client();
        $id = '0192f4e0-7a3b-7cde-8f12-3456789abcde';

        $client->request('GET', '/paiement/simulation/'.$id);
        self::assertResponseRedirects('/connexion', 302);

        $client->request('POST', '/paiement/simulation/'.$id.'/succes', ['_token' => 'csrf-token']);
        self::assertResponseRedirects('/connexion', 302);
    }

    public function testLaCommandeDUnAutreClientEstIntrouvable(): void
    {
        [$client, , $commande] = $this->scenario();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/paiement/simulation/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        $this->poster($client, $commande, 'succes');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->statutEnBase($commande));
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayables(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'annulée' => [OrderStatus::Cancelled];
        yield 'expédiée' => [OrderStatus::Shipped];
    }

    #[DataProvider('statutsNonPayables')]
    public function testLeProprietaireEstRedirigeVersLeDetailSiLaCommandeNEstPlusEnAttente(OrderStatus $statut): void
    {
        [$client, , $commande, $produit] = $this->scenario($statut);
        $detail = '/mon-compte/commandes/'.$commande->getId()->toRfc4122();

        $client->request('GET', '/paiement/simulation/'.$commande->getId()->toRfc4122());
        self::assertResponseRedirects($detail, 302);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Cette commande a déjà été traitée.');

        $this->poster($client, $commande, 'succes');
        self::assertResponseRedirects($detail, 302);
        self::assertSame($statut->value, $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->emailsEnFile());
    }

    public function testUnJetonInvalideSurUneCommandeEtrangereResteUne404(): void
    {
        // Le contrôle d'accès précède le CSRF : aucun oracle d'existence.
        [$client, , $commande] = $this->scenario(avecOrigine: false);
        $client->loginUser(UserFactory::createOne());

        $this->poster($client, $commande, 'succes', 'jeton-falsifie');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnIdentifiantInconnuEstIntrouvable(): void
    {
        [$client] = $this->scenario();

        $client->request('GET', '/paiement/simulation/0192f4e0-7a3b-7cde-8f12-3456789abcde');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUneIssueInvalideEstIntrouvable(): void
    {
        [$client, , $commande] = $this->scenario();

        $this->poster($client, $commande, 'remboursement');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->statutEnBase($commande));
    }

    public function testLaPageDeSimulationAfficheLesTroisBoutonsEtLAvertissement(): void
    {
        [$client, , $commande] = $this->scenario();

        $client->request('GET', '/paiement/simulation/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Simulation — aucun paiement réel');
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorCount(3, 'form[action*="/paiement/simulation/"] button[type="submit"]');
        self::assertSelectorExists('form[action$="/succes"] button');
        self::assertSelectorExists('form[action$="/echec"] button');
        self::assertSelectorExists('form[action$="/abandon"] button');
        self::assertSelectorCount(3, 'button[data-turbo-submits-with]');
    }

    // --- Issues ---

    public function testLeSuccesPayeLaCommandeVideLePanierEtEnvoieUnEmail(): void
    {
        [$client, , $commande, $produit] = $this->scenario(quantite: 2);

        $this->poster($client, $commande, 'succes');

        self::assertResponseRedirects('/mon-compte/commandes/'.$commande->getId()->toRfc4122(), 302);
        self::assertSame(1, $this->emailsEnFile(), 'Un e-mail de confirmation doit être mis en file.');
        self::assertSame([], $this->lirePanier($client), 'Le panier doit être vidé après paiement.');
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertSame(3, $this->stockEnBase($produit), 'Stock : 5 - 2.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Paiement accepté');
        self::assertSelectorTextContains('.flash-success', $commande->getReference());
        self::assertSelectorTextContains('body', 'Payée');
    }

    public function testLeSuccesEnRuptureAnnuleLaCommandeEtConserveLePanier(): void
    {
        [$client, , $commande, $produit] = $this->scenario(quantite: 2);
        $this->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        $this->poster($client, $commande, 'succes');

        self::assertResponseRedirects('/panier', 302);
        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(1, $this->stockEnBase($produit), 'Le stock ne doit pas être modifié.');
        self::assertSame(0, $this->emailsEnFile());
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->lirePanier($client), 'Le panier doit être conservé.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'n\'est plus disponible');
        self::assertSelectorTextContains('.flash-error', $commande->getReference());
    }

    public function testLEchecLaisseLaCommandeEnAttenteAvecUnMessageFlash(): void
    {
        [$client, , $commande, $produit] = $this->scenario(quantite: 2);

        $this->poster($client, $commande, 'echec');

        self::assertResponseRedirects('/commande/validation', 302);
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit), 'Stock intact après un échec.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->lirePanier($client), 'Panier intact après un échec.');
        self::assertSame(0, $this->emailsEnFile());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'fonds insuffisants');
    }

    public function testLAbandonAnnuleLaCommandeEtConserveLePanier(): void
    {
        [$client, , $commande, $produit] = $this->scenario(quantite: 2);

        $this->poster($client, $commande, 'abandon');

        self::assertResponseRedirects('/panier', 302);
        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->lirePanier($client), 'Panier intact après un abandon.');
        self::assertSame(0, $this->emailsEnFile());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'abandonné');
    }

    // --- CSRF ---

    /**
     * @return iterable<string, array{string}>
     */
    public static function issues(): iterable
    {
        yield 'succès' => ['succes'];
        yield 'échec' => ['echec'];
        yield 'abandon' => ['abandon'];
    }

    #[DataProvider('issues')]
    public function testUnJetonCsrfInvalideNeDeclencheAucuneTransition(string $issue): void
    {
        // Sans en-tête Origin ni jeton valide : la requête doit être refusée.
        [$client, , $commande, $produit] = $this->scenario(avecOrigine: false);

        $this->poster($client, $commande, $issue, 'jeton-falsifie');

        self::assertResponseRedirects('/paiement/simulation/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->emailsEnFile());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Votre session de paiement a expiré');
    }

    public function testUnPostSansJetonNeDeclencheAucuneTransition(): void
    {
        [$client, , $commande, $produit] = $this->scenario(avecOrigine: false);

        $client->request('POST', \sprintf('/paiement/simulation/%s/succes', $commande->getId()->toRfc4122()));

        self::assertResponseRedirects('/paiement/simulation/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->emailsEnFile());
    }

    // --- Détail de commande ---

    public function testLeDetailEnAttenteProposeDePayer(): void
    {
        [$client, , $commande] = $this->scenario();

        $crawler = $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $lien = $crawler->selectLink('Payer cette commande');
        self::assertCount(1, $lien);
        self::assertSame('/paiement/simulation/'.$commande->getId()->toRfc4122(), $lien->attr('href'));
    }

    #[DataProvider('statutsNonPayables')]
    public function testLeDetailNeProposePasDePayerHorsAttente(OrderStatus $statut): void
    {
        [$client, , $commande] = $this->scenario($statut);

        $client->request('GET', '/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a:contains("Payer cette commande")');
    }

    // --- Double confirmation ---

    public function testUneSecondeConfirmationEstRefuseeEtNeDecrementePasDeuxFoisLeStock(): void
    {
        [$client, , $commande, $produit] = $this->scenario(quantite: 2);

        $this->poster($client, $commande, 'succes');
        self::assertResponseRedirects();
        $emailsPremiere = $this->emailsEnFile();

        $this->poster($client, $commande, 'succes');

        self::assertResponseRedirects('/mon-compte/commandes/'.$commande->getId()->toRfc4122(), 302);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Cette commande a déjà été traitée.');
        self::assertSame(1, $emailsPremiere);
        self::assertSame(0, $this->emailsEnFile(), 'Aucun second e-mail.');
        self::assertSame(3, $this->stockEnBase($produit), 'Stock décrémenté une seule fois.');
        self::assertSame('paid', $this->statutEnBase($commande));
    }
}
