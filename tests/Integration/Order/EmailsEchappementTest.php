<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Enum\CancellationReason;
use App\Enum\OrderEmail;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Service\Order\OrderMailer;
use App\Tests\Support\CatalogDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Audit de sécurité de l'étape 17, B1 : les données saisies par le client (nom et adresse de livraison) et le nom
 * de produit figé sont échappés dans les quatre e-mails HTML. Le texte brut n'est pas concerné.
 */
final class EmailsEchappementTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private const string CHARGE = '<img src=x onerror=alert(1)>';

    /**
     * @return iterable<string, array{OrderEmail, array<string, string>}>
     */
    public static function emails(): iterable
    {
        yield 'confirmation' => [OrderEmail::Confirmation, []];
        yield 'expédiée' => [OrderEmail::Shipped, []];
        yield 'remboursée' => [OrderEmail::Refunded, []];
        yield 'annulée' => [OrderEmail::Cancelled, ['reason' => CancellationReason::Admin->value]];
    }

    /**
     * @param array<string, string> $contexte
     */
    #[DataProvider('emails')]
    public function testLesDonneesClientEtLeNomDeProduitSontEchappesDansLeHtml(OrderEmail $email, array $contexte): void
    {
        self::bootKernel();
        $produit = $this->creerProduit(['name' => self::CHARGE.' "guillemets" \'apostrophe\'', 'priceInCents' => 1000, 'stock' => 5]);
        $commande = OrderFactory::createOne([
            'customerEmail' => 'client@example.com',
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address(self::CHARGE.' "Julien"', self::CHARGE.' l\'allée', '69003', 'Lyon', self::CHARGE, 'FR'),
            'lines' => [[$produit, 1]],
        ]);

        self::getContainer()->get(OrderMailer::class)->send($commande, $email, $contexte);

        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $envoyes = $transport->getSent();
        self::assertCount(1, $envoyes);
        $message = $envoyes[0]->getMessage();
        self::assertInstanceOf(SendEmailMessage::class, $message);
        $courriel = $message->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        // Rendu réel, comme dans le worker : MessageListener -> BodyRenderer.
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new MessageEvent($courriel, Envelope::create($courriel), 'smtp'));
        $html = (string) $courriel->getHtmlBody();

        self::assertStringNotContainsString('<img src=x', $html, 'Aucune balise injectée.');
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html, 'Charge échappée et affichée telle quelle.');
        self::assertStringContainsString('&quot;guillemets&quot; &#039;apostrophe&#039;', $html, 'Guillemets du nom de produit échappés.');
        // Nom de livraison (salutation ou titre) et nom de produit dans les quatre e-mails.
        self::assertStringContainsString('&quot;Julien&quot;', $html, 'Nom de livraison échappé.');
        if (\in_array($email, [OrderEmail::Confirmation, OrderEmail::Shipped], true)) {
            self::assertStringContainsString('l&#039;allée', $html, 'Ligne d\'adresse échappée.');
            self::assertGreaterThanOrEqual(4, substr_count($html, '&lt;img src=x'), 'Nom, deux lignes d\'adresse et produit.');
        }
    }
}
