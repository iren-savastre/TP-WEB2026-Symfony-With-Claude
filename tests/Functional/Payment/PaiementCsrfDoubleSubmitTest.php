<?php

declare(strict_types=1);

namespace App\Tests\Functional\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : le jeton CSRF stateless « fake_payment » doit suivre le double-submit
 * (cookie + champ) dès que la session a été marquée « double-submit » (par la connexion),
 * car Symfony refuse alors le repli sur l'en-tête Origin (anti-rétrogradation).
 */
final class PaiementCsrfDoubleSubmitTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    private const JETON = 'jetonDoubleSubmitAleatoire0123456789';
    private const MESSAGE_EXPIRATION = 'Votre session de paiement a expiré';

    /** @return array{KernelBrowser, Order} */
    private function scenario(): array
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => 'julien@example.com']);
        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 129900, 'stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => $utilisateur,
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 2]],
        ]);
        $client->loginUser($utilisateur);
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 2]);

        return [$client, $commande];
    }

    private function statut(Order $commande): string
    {
        return (string) self::getContainer()->get(Connection::class)
            ->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    /**
     * POST sans en-tête Origin (comme un navigateur sans Origin) ; avec double-submit : cookie « csrf-token_<jeton> » + champ.
     */
    private function poster(KernelBrowser $client, Order $commande, string $issue, bool $doubleSubmit, bool $avecOrigine = false): void
    {
        if ($avecOrigine) {
            $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        }
        if ($doubleSubmit) {
            $client->getCookieJar()->set(new Cookie('csrf-token_'.self::JETON, 'csrf-token'));
        }
        $client->request('POST', \sprintf('/fr/paiement/simulation/%s/%s', $commande->getId()->toRfc4122(), $issue), [
            '_token' => $doubleSubmit ? self::JETON : 'csrf-token',
        ]);
    }

    public function testLesTroisFormulairesPortentLeChampJetonReconnuParLeScript(): void
    {
        [$client, $commande] = $this->scenario();

        $crawler = $client->request('GET', '/fr/paiement/simulation/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('form[action*="/fr/paiement/simulation/"]'), 'Trois formulaires de simulation attendus.');
        self::assertCount(
            3,
            $crawler->filter('form[action*="/fr/paiement/simulation/"] input[type="hidden"][name="_token"][data-controller="csrf-protection"]'),
            'Chaque formulaire doit porter un champ jeton avec data-controller="csrf-protection" (sinon pas de double-submit).',
        );
    }

    public function testSessionDejaMarqueeDoubleSubmitAccepteLePaiementAvecDoubleSubmitValide(): void
    {
        [$client, $commande] = $this->scenario();

        // Validation antérieure par double-submit (comme la connexion) : marque la session.
        $this->poster($client, $commande, 'echec', doubleSubmit: true);
        self::assertResponseRedirects('/fr/commande/validation');

        $this->poster($client, $commande, 'succes', doubleSubmit: true);

        self::assertResponseRedirects();
        self::assertSame('paid', $this->statut($commande), 'Le paiement doit être accepté avec un double-submit valide.');
    }

    public function testSessionDejaMarqueeDoubleSubmitRefuseLePaiementSansDoubleSubmit(): void
    {
        [$client, $commande] = $this->scenario();

        $this->poster($client, $commande, 'echec', doubleSubmit: true);
        // Reproduction du bug : seul l'en-tête Origin est valide, pas de double-submit.
        $this->poster($client, $commande, 'succes', doubleSubmit: false, avecOrigine: true);

        self::assertResponseRedirects('/fr/paiement/simulation/'.$commande->getId()->toRfc4122());
        $crawler = $client->followRedirect();
        self::assertStringContainsString(self::MESSAGE_EXPIRATION, $crawler->filter('.flashes')->text(), "Le message d'expiration doit s'afficher.");
        self::assertSame('pending_payment', $this->statut($commande), 'Sans double-submit, la commande ne doit pas être payée.');
    }
}
