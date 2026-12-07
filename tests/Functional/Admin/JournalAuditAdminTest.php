<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\EspionJournalAdmin;
use Doctrine\DBAL\Connection;
use Monolog\Level;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Journal d'audit du back-office (canal Monolog « admin ») : qui a fait quoi, avec valeurs avant/après
 * uniquement pour une liste blanche de champs, et jamais de donnée personnelle ni de secret.
 */
final class JournalAuditAdminTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private User $admin;
    private EspionJournalAdmin $journal;

    private function connecter(): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->admin = UserFactory::new()->admin()->create(['email' => 'secret.admin@example.com']);
        $client->loginUser($this->admin);
        $this->journal = EspionJournalAdmin::brancher(self::getContainer());

        return $client;
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    private function soumettreEdition(KernelBrowser $client, string $url, string $formulaire, array $valeurs): void
    {
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[name="'.$formulaire.'"]')->form($valeurs));
    }

    private function urlProduit(Product $produit, string $suffixe = ''): string
    {
        return '/admin/product/'.$produit->getId()->toRfc4122().$suffixe;
    }

    public function testModificationDesRolesJournaliseAvantEtApres(): void
    {
        $client = $this->connecter();
        $cible = UserFactory::createOne(['email' => 'cible.client@example.com']);

        $this->soumettreEdition($client, '/admin/user/'.$cible->getId()->toRfc4122().'/edit', 'User', ['User[roles]' => ['ROLE_USER', 'ROLE_ADMIN']]);

        $entrees = $this->journal->parAction('update', Level::Info);
        self::assertCount(1, $entrees, 'Une seule entrée de modification est attendue.');
        $contexte = $entrees[0]->context;
        self::assertSame('User', $contexte['entity']);
        self::assertSame($cible->getId()->toRfc4122(), $contexte['id']);
        self::assertSame($this->admin->getId()->toRfc4122(), $contexte['admin'], "Le contexte porte l'UUID de l'administrateur.");
        self::assertContains('roles', $contexte['fields']);
        self::assertContains('ROLE_ADMIN', $contexte['values']['roles']['apres']);
        self::assertNotContains('ROLE_ADMIN', $contexte['values']['roles']['avant']);
    }

    public function testModificationDuPrixJournaliseAvantEtApres(): void
    {
        $client = $this->connecter();
        $produit = $this->creerProduit(['priceInCents' => 125000]);

        $this->soumettreEdition($client, $this->urlProduit($produit, '/edit'), 'Product', ['Product[priceInCents]' => '1500']);

        $entrees = $this->journal->parAction('update');
        self::assertCount(1, $entrees);
        $valeurs = $entrees[0]->context['values']['priceInCents'] ?? null;
        self::assertNotNull($valeurs, 'Le prix est dans la liste blanche.');
        self::assertSame(125000, $valeurs['avant']);
        self::assertSame(150000, $valeurs['apres'], 'Saisie en euros (1500), journalisée en centimes.');
    }

    public function testChampHorsListeBlancheNeJournaliseQueSonNom(): void
    {
        $client = $this->connecter();
        $cible = UserFactory::createOne(['firstName' => 'Anciennom', 'lastName' => 'Dupont', 'email' => 'cible.client@example.com']);

        $this->soumettreEdition($client, '/admin/user/'.$cible->getId()->toRfc4122().'/edit', 'User', ['User[firstName]' => 'Nouveauprenom']);

        $entrees = $this->journal->parAction('update');
        self::assertCount(1, $entrees);
        self::assertContains('firstName', $entrees[0]->context['fields']);
        self::assertSame([], $entrees[0]->context['values'], 'Aucune valeur pour un champ hors liste blanche.');
        $texte = $this->journal->toutEnTexte();
        self::assertStringNotContainsString('Anciennom', $texte, 'Ancienne valeur jamais journalisée.');
        self::assertStringNotContainsString('Nouveauprenom', $texte, 'Nouvelle valeur jamais journalisée.');
    }

    public function testLeContexteNeContientJamaisDeDonneeSensible(): void
    {
        $client = $this->connecter();
        $cible = UserFactory::createOne(['email' => 'cible.client@example.com']);
        $hash = $this->admin->getPassword();

        $this->soumettreEdition($client, '/admin/user/'.$cible->getId()->toRfc4122().'/edit', 'User', ['User[roles]' => ['ROLE_USER', 'ROLE_ADMIN']]);

        $texte = $this->journal->toutEnTexte();
        self::assertStringNotContainsString('secret.admin@example.com', $texte, "L'e-mail de l'admin n'est jamais journalisé.");
        self::assertStringNotContainsString('cible.client@example.com', $texte, "L'e-mail du client n'est jamais journalisé.");
        self::assertStringNotContainsString((string) $hash, $texte, 'Le hash du mot de passe ne figure jamais dans le journal.');
        self::assertStringNotContainsString(UserFactory::DEFAULT_PASSWORD, $texte);
        self::assertStringNotContainsStringIgnoringCase('_token', $texte, 'Aucun jeton dans le journal.');
    }

    public function testCreationEtSuppressionSontJournaliseesAvecLIdentifiant(): void
    {
        $client = $this->connecter();
        $categorie = $this->creerCategorie('Anches');

        $crawler = $client->request('GET', '/admin/category/new');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[name="Category"]')->form(['Category[name]' => 'Becs']));

        $creations = $this->journal->parAction('create');
        self::assertCount(1, $creations);
        self::assertSame('Category', $creations[0]->context['entity']);
        self::assertNotEmpty($creations[0]->context['id']);

        $idCategorie = (string) $categorie->getId();
        $crawler = $client->request('GET', '/admin/category');
        $jeton = (string) $crawler->filter('#action-confirmation-form input[name=token]')->attr('value');
        $client->request('POST', '/admin/category/'.$idCategorie.'/delete', ['token' => $jeton]);

        $suppressions = $this->journal->parAction('delete');
        self::assertCount(1, $suppressions);
        self::assertSame('Category', $suppressions[0]->context['entity']);
        self::assertSame($idCategorie, $suppressions[0]->context['id']);
    }

    public function testSuppressionEnLotEstJournaliseePourChaqueEntite(): void
    {
        $client = $this->connecter();
        $a = $this->creerCategorie('Lot A');
        $b = $this->creerCategorie('Lot B');

        $crawler = $client->request('GET', '/admin/category');
        $action = $crawler->filter('[data-action-batch][data-action-url]');
        self::assertGreaterThan(0, $action->count(), 'Action de suppression en lot proposée.');
        $client->request('POST', (string) $action->first()->attr('data-action-url'), [
            'batchActionName' => 'batchDelete',
            'batchActionUrl' => (string) $action->first()->attr('data-action-url'),
            'batchActionEntityIds' => [(string) $a->getId(), (string) $b->getId()],
            'entityFqcn' => Category::class,
            'batchActionCsrfToken' => (string) $action->first()->attr('data-action-csrf-token'),
        ]);

        $ids = array_map(static fn (\Monolog\LogRecord $r): ?string => $r->context['id'], $this->journal->parAction('delete'));
        sort($ids);
        $attendus = [(string) $a->getId(), (string) $b->getId()];
        sort($attendus);
        self::assertSame($attendus, $ids, 'Une entrée « delete » par catégorie supprimée en lot.');
    }

    public function testTransitionAdminJournaliseReferenceTransitionEtStatuts(): void
    {
        $client = $this->connecter();
        $commande = $this->commandeEnStatut(OrderStatus::Paid);
        $url = '/admin/order/'.$commande->getId()->toRfc4122();

        $crawler = $client->request('GET', $url);
        $client->request('POST', (string) $crawler->filter('form[action*="/expedier"]')->attr('action'));

        $entrees = $this->journal->parAction('transition', Level::Info);
        self::assertCount(1, $entrees);
        $contexte = $entrees[0]->context;
        self::assertSame('Order', $contexte['entity']);
        self::assertSame($commande->getId()->toRfc4122(), $contexte['id']);
        self::assertSame($commande->getReference(), $contexte['reference']);
        self::assertSame('ship', $contexte['transition']);
        self::assertSame('paid', $contexte['status_before']);
        self::assertSame('shipped', $contexte['status_after']);
        self::assertSame($this->admin->getId()->toRfc4122(), $contexte['admin']);
    }

    public function testRemboursementAdminEstJournalise(): void
    {
        $client = $this->connecter();
        $commande = $this->commandeEnStatut(OrderStatus::Shipped);

        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $client->request('POST', (string) $crawler->filter('form[action*="/rembourser"]')->attr('action'));

        $entrees = $this->journal->parAction('transition', Level::Info);
        self::assertCount(1, $entrees);
        self::assertSame('refund', $entrees[0]->context['transition']);
        self::assertSame('shipped', $entrees[0]->context['status_before']);
        self::assertSame('refunded', $entrees[0]->context['status_after']);
    }

    public function testJetonCsrfInvalideEstJournaliseEnWarning(): void
    {
        $client = $this->connecter();
        $commande = $this->commandeEnStatut(OrderStatus::Paid);

        $client->request('POST', '/admin/order/'.$commande->getId()->toRfc4122().'/expedier?_token=invalide');

        self::assertCount(0, $this->journal->parAction('transition', Level::Info), 'Aucune transition réussie.');
        $refus = $this->journal->parAction('transition', Level::Warning);
        self::assertCount(1, $refus);
        self::assertSame('csrf_invalide', $refus[0]->context['raison']);
        self::assertSame('ship', $refus[0]->context['transition']);
        self::assertStringNotContainsString('invalide?', $this->journal->toutEnTexte());
        self::assertSame('paid', $this->statut($commande->getId()->toBinary()));
    }

    public function testTransitionInterditeEstJournaliseeEnWarning(): void
    {
        $client = $this->connecter();
        $commande = $this->commandeEnStatut(OrderStatus::Paid);
        $url = '/admin/order/'.$commande->getId()->toRfc4122();

        // Jeton valide pris sur « rembourser », rejoué sur « annuler » (impossible depuis « payée »).
        $crawler = $client->request('GET', $url);
        parse_str((string) parse_url((string) $crawler->filter('form[action*="/rembourser"]')->attr('action'), \PHP_URL_QUERY), $query);
        $client->request('POST', $url.'/annuler?_token='.$query['_token']);

        $refus = $this->journal->parAction('transition', Level::Warning);
        self::assertCount(1, $refus);
        self::assertSame('cancel', $refus[0]->context['transition']);
        self::assertSame($commande->getReference(), $refus[0]->context['reference']);
        self::assertNotEmpty($refus[0]->context['raison']);
    }

    public function testAjustementDeStockEstJournaliseViaLeFormulaire(): void
    {
        $client = $this->connecter();
        $produit = $this->creerProduit(['stock' => 5]);

        $crawler = $client->request('GET', $this->urlProduit($produit, '/ajuster-stock'));
        $client->submit($crawler->selectButton("Enregistrer l'ajustement")->form(['stock_adjustment[delta]' => '7']));

        $entrees = $this->journal->parAction('stock_adjust');
        self::assertCount(1, $entrees);
        self::assertSame(7, $entrees[0]->context['delta']);
        self::assertSame(5, $entrees[0]->context['stock_before']);
        self::assertSame(12, $entrees[0]->context['stock_after']);
        self::assertSame($this->admin->getId()->toRfc4122(), $entrees[0]->context['admin']);
    }

    private function commandeEnStatut(OrderStatus $statut): \App\Entity\Order
    {
        $produit = $this->creerProduit(['priceInCents' => 250000]);

        return OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 1]],
        ]);
    }

    private function statut(string $idBinaire): string
    {
        return (string) self::getContainer()->get(Connection::class)->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$idBinaire]);
    }
}
