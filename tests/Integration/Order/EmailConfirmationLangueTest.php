<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\OrderPaymentService;
use App\Tests\Support\CatalogDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * E-mail de confirmation dans la langue de la commande (ADR 0008 §7) : le rendu passe par le vrai
 * écouteur de mailer (BodyRenderer + LocaleSwitcher), comme dans le worker Messenger, alors que la
 * requête courante et la locale du traducteur sont en français.
 */
final class EmailConfirmationLangueTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{AppLocale, ?string, ?string, string, string, ?string}> [langue, objet, titre, prix, pays, libellé du total] ; null : texte issu du traducteur (le roumain est en cours de relecture)
     */
    public static function langues(): iterable
    {
        yield 'nl' => [AppLocale::Nl, 'Bevestiging van uw bestelling', 'Bedankt voor uw bestelling, Julien Martin', "€\u{00A0}1.234,56", 'België', 'Totaal incl. btw: '];
        yield 'en' => [AppLocale::En, 'Confirmation of your order', 'Thank you for your order, Julien Martin', '€1,234.56', 'Belgium', 'Total incl. VAT: '];
        yield 'ro' => [AppLocale::Ro, null, null, "1.234,56\u{00A0}€", Countries::getName('BE', 'ro'), null];
        yield 'fr' => [AppLocale::Fr, 'Confirmation de votre commande', 'Merci pour votre commande, Julien Martin', "1\u{202F}234,56\u{00A0}€", 'Belgique', 'Total TTC : '];
    }

    #[DataProvider('langues')]
    public function testLEmailEstRenduDansLaLangueDeLaCommandeMemeSiLaRequeteEstEnFrancais(
        AppLocale $langue,
        ?string $objet,
        ?string $titre,
        string $prix,
        string $pays,
        ?string $libelleTotal,
    ): void {
        self::bootKernel();
        // Contexte « français » : requête courante et traducteur, comme un client qui aurait changé de langue après le checkout.
        $requete = Request::create('/fr/paiement');
        $requete->setLocale('fr');
        self::getContainer()->get(RequestStack::class)->push($requete);
        $traducteur = self::getContainer()->get('translator');
        $traducteur->setLocale('fr');
        $titre ??= $traducteur->trans('order_confirmation.heading', ['name' => 'Julien Martin'], 'emails', $langue->value);
        $ligneTotale = null === $libelleTotal
            ? $traducteur->trans('order_confirmation.text.total_line', ['total' => $prix], 'emails', $langue->value)
            : $libelleTotal.$prix;

        $produit = $this->creerProduit(['name' => 'Clarinette Buffet R13', 'priceInCents' => 123456, 'stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com']),
            'status' => OrderStatus::PendingPayment,
            'locale' => $langue,
            'shippingAddress' => OrderFactory::address('Julien Martin', '8 place Saint-Lambert', '4000', 'Liège', null, 'BE'),
            'lines' => [[$produit, 1]],
        ]);

        self::getContainer()->get(OrderPaymentService::class)->confirm($commande);

        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $messages = array_values(array_filter($transport->getSent(), static fn ($e): bool => $e->getMessage() instanceof SendEmailMessage));
        self::assertCount(1, $messages);
        $courriel = $messages[0]->getMessage()->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertSame($langue->value, $courriel->getLocale());
        $objetAttendu = null === $objet
            ? $traducteur->trans('order_confirmation.subject', ['reference' => $commande->getReference()], 'emails', $langue->value)
            : $objet.' '.$commande->getReference();
        self::assertSame($objetAttendu, $courriel->getSubject());

        // Rendu réel : MessageListener -> BodyRenderer -> LocaleSwitcher::runWithLocale().
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new MessageEvent($courriel, Envelope::create($courriel), 'smtp'));

        $html = (string) $courriel->getHtmlBody();
        $texte = (string) $courriel->getTextBody();
        self::assertStringContainsString($titre, $html);
        self::assertStringContainsString($prix, $html, 'Prix au format de la langue de la commande.');
        self::assertStringContainsString($pays, $html, 'Pays dans la langue de la commande.');
        self::assertStringContainsString('<strong>'.$commande->getReference().'</strong>', $html, 'Référence en gras, insérée après échappement du texte traduit (B2).');
        self::assertStringNotContainsString('%reference%', $html);
        self::assertStringContainsString($titre, $texte);
        self::assertStringContainsString($ligneTotale, $texte);
        self::assertStringContainsString($pays, $texte);

        self::assertSame('fr', $traducteur->getLocale(), 'La locale du contexte appelant est restaurée après le rendu.');
    }

    /** ADR 0013 § 6 : le nom copié dans la commande est celui de sa langue ; l'e-mail le lit sans changement. */
    public function testLEmailRoumainAfficheLeNomRoumainDuProduit(): void
    {
        self::bootKernel();
        $requete = Request::create('/fr/paiement');
        $requete->setLocale('fr');
        self::getContainer()->get(RequestStack::class)->push($requete);

        $produit = $this->creerProduit([
            'name' => 'Nai de concert 22 tubes',
            'priceInCents' => 89000,
            'stock' => 5,
            'translations' => ['ro' => ['name' => 'Nai de concert cu 22 de tuburi'], 'en' => ['name' => 'Concert nai, 22 pipes']],
        ]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'ioana@example.com']),
            'status' => OrderStatus::PendingPayment,
            'locale' => AppLocale::Ro,
            'shippingAddress' => OrderFactory::address('Ioana Popescu', 'Strada Lipscani 10', '030031', 'București', null, 'RO'),
            'lines' => [[$produit, 1]],
        ]);
        self::assertSame('Nai de concert cu 22 de tuburi', $commande->getItems()->first()->getProductName(), 'Snapshot dans la langue de la commande.');

        self::getContainer()->get(OrderPaymentService::class)->confirm($commande);

        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $messages = array_values(array_filter($transport->getSent(), static fn ($e): bool => $e->getMessage() instanceof SendEmailMessage));
        self::assertCount(1, $messages);
        $courriel = $messages[0]->getMessage()->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new MessageEvent($courriel, Envelope::create($courriel), 'smtp'));

        foreach (['HTML' => (string) $courriel->getHtmlBody(), 'texte' => (string) $courriel->getTextBody()] as $format => $corps) {
            self::assertStringContainsString('Nai de concert cu 22 de tuburi', $corps, "Nom roumain dans l'e-mail ($format).");
            self::assertStringNotContainsString('Nai de concert 22 tubes', $corps, "Pas de nom français dans l'e-mail roumain ($format).");
        }
    }
}
