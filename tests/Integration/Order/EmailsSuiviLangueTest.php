<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\AdminOrderTransitions;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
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
use Symfony\Component\Messenger\Envelope as EnveloppeMessenger;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * E-mails de suivi « expédiée », « remboursée », « annulée » (ADR 0011 §6) rendus dans la langue de la commande
 * par le vrai écouteur de mailer (BodyRenderer + LocaleSwitcher), alors que la requête et le traducteur sont en
 * français ; puis rendus après un aller-retour par le sérialiseur du transport Doctrine, comme dans le worker.
 * Les textes attendus sont relus dans le catalogue de la langue (les traductions roumaines sont relues par
 * l'utilisateur) ; les objets fr / en / nl sont en clair pour repérer un catalogue mal branché.
 */
final class EmailsSuiviLangueTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private const string PRODUIT = 'Nai Zamfir 22 tuburi';

    /** Noms de la boutique validés par l'utilisateur (amendement de l'ADR 0009, 2026-12-10). */
    private const array NOMS = [
        'fr' => 'Souffle des Carpates',
        'en' => 'Breath of the Carpathians',
        'nl' => 'Adem van de Karpaten',
        'ro' => 'Suflul Carpaților',
    ];

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function traducteur(): TranslatorInterface
    {
        return self::getContainer()->get('translator');
    }

    /** Contexte « français » : requête courante et traducteur, comme un administrateur du back-office. */
    private function contexteFrancais(): void
    {
        $requete = Request::create('/admin/order');
        $requete->setLocale('fr');
        self::getContainer()->get(RequestStack::class)->push($requete);
        self::getContainer()->get('translator')->setLocale('fr');
    }

    /**
     * Commande de 2 x 617,28 € (total 1 234,56 €) livrée à Liège, relue depuis la base (lignes non chargées).
     */
    private function commande(AppLocale $langue, OrderStatus $statut): Order
    {
        $produit = $this->creerProduit(['name' => self::PRODUIT, 'priceInCents' => 61728, 'stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com']),
            'status' => $statut,
            'locale' => $langue,
            'shippingAddress' => OrderFactory::address('Julien Martin', '8 place Saint-Lambert', '4000', 'Liège', 'Boîte 3', 'BE'),
            'lines' => [[$produit, 2]],
        ]);
        $id = $commande->getId();
        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $id);
        self::assertNotNull($relue);

        return $relue;
    }

    /**
     * @return list<SendEmailMessage>
     */
    private function messagesEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $messages = [];
        foreach ($transport->getSent() as $enveloppe) {
            if ($enveloppe->getMessage() instanceof SendEmailMessage) {
                $messages[] = $enveloppe->getMessage();
            }
        }

        return $messages;
    }

    /** Rendu réel : MessageListener -> BodyRenderer -> LocaleSwitcher::runWithLocale(), comme avant l'envoi SMTP. */
    private function rendre(TemplatedEmail $courriel): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new MessageEvent($courriel, Envelope::create($courriel), 'smtp'));
    }

    private static function html(string $texte): string
    {
        return htmlspecialchars($texte, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @return array{OrderStatus, OrderTransition, string}
     */
    private static function scenario(string $email): array
    {
        return match ($email) {
            'expédiée' => [OrderStatus::Paid, OrderTransition::Ship, 'order_shipped'],
            'remboursée' => [OrderStatus::Shipped, OrderTransition::Refund, 'order_refunded'],
            'annulée' => [OrderStatus::PendingPayment, OrderTransition::Cancel, 'order_cancelled'],
            default => throw new \LogicException('E-mail inconnu : '.$email),
        };
    }

    /**
     * @return iterable<string, array{AppLocale, string, ?string, string, string}> [langue, e-mail, objet (null : catalogue), prix unitaire, total]
     */
    public static function languesEtEmails(): iterable
    {
        $prix = [
            'fr' => ["617,28\u{00A0}€", "1\u{202F}234,56\u{00A0}€"],
            'en' => ['€617.28', '€1,234.56'],
            'nl' => ["€\u{00A0}617,28", "€\u{00A0}1.234,56"],
            'ro' => ["617,28\u{00A0}€", "1.234,56\u{00A0}€"],
        ];
        $objets = [
            'fr' => ['expédiée' => 'Votre commande %s a été expédiée', 'remboursée' => 'Remboursement de votre commande %s', 'annulée' => 'Annulation de votre commande %s'],
            'en' => ['expédiée' => 'Your order %s has been dispatched', 'remboursée' => 'Refund of your order %s', 'annulée' => 'Cancellation of your order %s'],
            'nl' => ['expédiée' => 'Uw bestelling %s is verzonden', 'remboursée' => 'Terugbetaling van uw bestelling %s', 'annulée' => 'Annulering van uw bestelling %s'],
        ];
        foreach (AppLocale::cases() as $langue) {
            foreach (['expédiée', 'remboursée', 'annulée'] as $email) {
                yield $langue->value.' '.$email => [$langue, $email, $objets[$langue->value][$email] ?? null, ...$prix[$langue->value]];
            }
        }
    }

    #[DataProvider('languesEtEmails')]
    public function testLEmailEstRenduDansLaLangueDeLaCommandeMemeSiLeBackOfficeEstEnFrancais(
        AppLocale $langue,
        string $email,
        ?string $objet,
        string $prixUnitaire,
        string $total,
    ): void {
        self::bootKernel();
        $this->contexteFrancais();
        [$statut, $transition, $section] = self::scenario($email);
        $commande = $this->commande($langue, $statut);
        $reference = $commande->getReference();
        $l = $langue->value;
        $t = fn (string $cle, array $parametres = []): string => $this->traducteur()->trans($cle, $parametres, 'emails', $l);

        self::getContainer()->get(AdminOrderTransitions::class)->apply($commande, $transition);

        $messages = $this->messagesEnFile();
        self::assertCount(1, $messages, 'Un seul e-mail par transition.');
        $courriel = $messages[0]->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertSame($l, $courriel->getLocale());
        self::assertSame('julien@example.com', $courriel->getTo()[0]->getAddress());
        self::assertSame(self::NOMS[$l], $courriel->getFrom()[0]->getName(), 'Expéditeur nommé dans la langue de la commande.');
        self::assertSame(self::NOMS[$l], $courriel->getContext()['shopName'] ?? null, 'Nom déjà traduit (chaîne) dans le contexte.');
        self::assertSame(null === $objet ? $t($section.'.subject', ['reference' => $reference]) : \sprintf($objet, $reference), $courriel->getSubject());

        $this->rendre($courriel);
        $html = (string) $courriel->getHtmlBody();
        $texte = (string) $courriel->getTextBody();

        // Commun : salutation, message avec la référence en gras, récapitulatif, total, signature, mention.
        $corpsHtml = str_replace('%reference%', '<strong>'.$reference.'</strong>', self::html($t($section.'.body', ['reference' => '%reference%'])));
        self::assertStringContainsString($corpsHtml, $html, 'Référence en gras, insérée après échappement du texte traduit.');
        self::assertStringNotContainsString('%reference%', $html);
        self::assertStringContainsString($t($section.'.body', ['reference' => $reference]), $texte);
        foreach (['html' => $html, 'texte' => $texte] as $format => $corps) {
            $e = 'html' === $format ? self::html(...) : static fn (string $s): string => $s;
            self::assertStringContainsString($e($t('order_email.greeting', ['name' => 'Julien Martin'])), $corps, $format);
            self::assertStringContainsString(self::PRODUIT, $corps, $format);
            self::assertStringContainsString($prixUnitaire, $corps, 'Prix unitaire au format de la langue : '.$format);
            self::assertStringContainsString($total, $corps, 'Total au format de la langue : '.$format);
            self::assertStringContainsString($e($t('order_email.team', ['shop_name' => self::NOMS[$l]])), $corps, $format);
            self::assertStringContainsString($e($t('order_email.disclaimer')), $corps, $format);
            if (AppLocale::Fr !== $langue) {
                self::assertStringNotContainsString($e($this->traducteur()->trans($section.'.body', ['reference' => $reference], 'emails', 'fr')), $corps, 'Aucun texte français : '.$format);
            }
        }
        self::assertStringContainsString($t('order_email.text.total_line', ['total' => $total]), $texte);
        self::assertStringContainsString($t('order_email.text.item_line', ['name' => self::PRODUIT, 'quantity' => 2, 'unit_price' => $prixUnitaire, 'line_total' => $total]), $texte);

        // Éléments propres à chaque e-mail.
        $pays = Countries::getName('BE', $l);
        if ('expédiée' === $email) {
            foreach (['html' => $html, 'texte' => $texte] as $format => $corps) {
                self::assertStringContainsString('8 place Saint-Lambert', $corps, $format);
                self::assertStringContainsString('Boîte 3', $corps, $format);
                self::assertStringContainsString('4000 Liège', $corps, $format);
                self::assertStringContainsString($pays, $corps, 'Pays dans la langue de la commande : '.$format);
            }
            self::assertStringContainsString(self::html($t('order_email.shipping_address')), $html);
            self::assertStringContainsString($t('order_email.text.shipping_address'), $texte);
        } else {
            self::assertStringNotContainsString('Saint-Lambert', $html.$texte, 'Adresse seulement dans « expédiée ».');
        }
        if ('remboursée' === $email) {
            $montant = $t('order_refunded.amount', ['amount' => $total]);
            self::assertStringContainsString(self::html($montant), $html, 'Montant remboursé = total de la commande.');
            self::assertStringContainsString($montant, $texte);
        }
        if ('annulée' === $email) {
            foreach (['html' => $html, 'texte' => $texte] as $format => $corps) {
                $e = 'html' === $format ? self::html(...) : static fn (string $s): string => $s;
                self::assertStringContainsString($e($t('order_cancelled.reason.admin')), $corps, 'Raison « boutique » : '.$format);
                self::assertStringNotContainsString($e($t('order_cancelled.reason.out_of_stock')), $corps, $format);
                self::assertStringContainsString($e($t('order_cancelled.no_charge')), $corps, $format);
            }
        }

        self::assertSame('fr', $this->traducteur()->getLocale(), 'La locale du contexte appelant est restaurée après le rendu.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emails(): iterable
    {
        yield 'expédiée' => ['expédiée'];
        yield 'remboursée' => ['remboursée'];
        yield 'annulée' => ['annulée'];
    }

    /**
     * Le worker relit le message sérialisé dans messenger_messages, sans EntityManager pour charger les lignes :
     * elles doivent voyager avec l'e-mail (OrderMailer en copie les valeurs dans OrderEmailView avant la mise en file).
     */
    #[DataProvider('emails')]
    public function testLEmailResteCompletApresSerialisationParLeTransportEtEntityManagerVide(string $email): void
    {
        self::bootKernel();
        $this->contexteFrancais();
        [$statut, $transition, $section] = self::scenario($email);
        $commande = $this->commande(AppLocale::Ro, $statut);
        $reference = $commande->getReference();
        $lignes = $commande->getItems();
        self::assertInstanceOf(PersistentCollection::class, $lignes);
        self::assertFalse($lignes->isInitialized(), 'Précondition : lignes non chargées, comme une commande relue en back-office.');

        self::getContainer()->get(AdminOrderTransitions::class)->apply($commande, $transition);

        $messages = $this->messagesEnFile();
        self::assertCount(1, $messages);
        $serialiseur = new PhpSerializer();
        $encode = $serialiseur->encode(new EnveloppeMessenger($messages[0]));
        $this->em()->clear();
        $decode = $serialiseur->decode($encode)->getMessage();
        self::assertInstanceOf(SendEmailMessage::class, $decode);
        $courriel = $decode->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertSame('ro', $courriel->getLocale());
        self::assertSame('Suflul Carpaților', $courriel->getFrom()[0]->getName(), 'Expéditeur roumain après désérialisation.');

        $this->rendre($courriel);
        $html = (string) $courriel->getHtmlBody();
        $texte = (string) $courriel->getTextBody();

        $total = "1.234,56\u{00A0}€";
        foreach (['html' => $html, 'texte' => $texte] as $format => $corps) {
            self::assertStringContainsString($reference, $corps, $format);
            self::assertStringContainsString(self::PRODUIT, $corps, 'Lignes présentes après désérialisation : '.$format);
            self::assertStringContainsString("617,28\u{00A0}€", $corps, $format);
            self::assertStringContainsString($total, $corps, $format);
            self::assertStringContainsString('Suflul Carpaților', $corps, 'Nom roumain de la boutique rendu par le worker : '.$format);
            self::assertStringNotContainsString('Souffle des Carpates', $corps, 'Aucun nom français : '.$format);
        }
        self::assertStringContainsString($this->traducteur()->trans($section.'.body', ['reference' => $reference], 'emails', 'ro'), $texte);
        if ('expédiée' === $email) {
            self::assertStringContainsString('4000 Liège', $texte);
            self::assertStringContainsString(Countries::getName('BE', 'ro'), $texte);
        }
        if ('annulée' === $email) {
            self::assertStringContainsString($this->traducteur()->trans('order_cancelled.reason.admin', [], 'emails', 'ro'), $texte, 'La raison (chaîne) survit à la sérialisation.');
        }
    }
}
