<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Dto\Email\OrderEmailView;
use App\Entity\Order;
use App\Enum\AppLocale;
use App\Enum\CancellationReason;
use App\EventSubscriber\OrderStatusEmailSubscriber;
use App\Service\Order\OrderMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Abonné des e-mails de suivi (ADR 0011 §1 à §3) : un e-mail par transition ship / refund, liste blanche
 * des raisons pour cancel, langue de la commande. OrderMailer (final) est réel, seul le mailer est simulé.
 */
final class OrderStatusEmailSubscriberTest extends TestCase
{
    /** @var list<RawMessage> */
    private array $envoyes = [];

    /** @var list<array{string, array<string, mixed>, ?string, ?string}> */
    private array $traductions = [];

    private function abonne(): OrderStatusEmailSubscriber
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
            $this->envoyes[] = $message;
        });
        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willReturnCallback(function (string $cle, array $parametres = [], ?string $domaine = null, ?string $langue = null): string {
            $this->traductions[] = [$cle, $parametres, $domaine, $langue];

            // Nom de la boutique : clé « brand.name » du domaine « messages », traduite dans la langue de la commande.
            return 'brand.name' === $cle ? 'nom traduit ('.$langue.')' : 'objet traduit : '.$cle;
        });

        return new OrderStatusEmailSubscriber(new OrderMailer($mailer, $traducteur, 'boutique@example.com'));
    }

    private function commande(AppLocale $langue = AppLocale::Ro): Order
    {
        return (new Order($langue))->setCustomerEmail('client@example.com');
    }

    /**
     * @param array<string, mixed> $contexte
     */
    private static function evenement(object $sujet, array $contexte = []): CompletedEvent
    {
        return new CompletedEvent($sujet, new Marking(), null, null, $contexte);
    }

    private function seulEmail(): TemplatedEmail
    {
        self::assertCount(1, $this->envoyes, 'Exactement un e-mail doit partir.');
        $email = $this->envoyes[0];
        self::assertInstanceOf(TemplatedEmail::class, $email);

        return $email;
    }

    /**
     * @return iterable<string, array{string, string}> [méthode de l'abonné, nom des gabarits / section du catalogue]
     */
    public static function expeditionEtRemboursement(): iterable
    {
        yield 'expédiée' => ['onShipped', 'order_shipped'];
        yield 'remboursée' => ['onRefunded', 'order_refunded'];
    }

    #[DataProvider('expeditionEtRemboursement')]
    public function testExpeditionEtRemboursementEnvoientLEmailDansLaLangueDeLaCommande(string $methode, string $nom): void
    {
        $commande = $this->commande(AppLocale::Nl);

        $this->abonne()->{$methode}(self::evenement($commande));

        $email = $this->seulEmail();
        self::assertSame('nl', $email->getLocale(), 'Langue de la commande, pas celle de la requête.');
        self::assertSame('client@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('boutique@example.com', $email->getFrom()[0]->getAddress());
        self::assertSame('nom traduit (nl)', $email->getFrom()[0]->getName(), 'Expéditeur nommé dans la langue de la commande.');
        self::assertSame('objet traduit : '.$nom.'.subject', $email->getSubject());
        self::assertSame([['brand.name', [], 'messages', 'nl'], [$nom.'.subject', ['reference' => $commande->getReference()], 'emails', 'nl']], $this->traductions, 'Nom et objet traduits dans la langue de la commande.');
        self::assertSame('emails/'.$nom.'.html.twig', $email->getHtmlTemplate());
        self::assertSame('emails/'.$nom.'.txt.twig', $email->getTextTemplate());
        self::assertEquals(OrderEmailView::fromOrder($commande), $email->getContext()['order'] ?? null, 'Vue en valeurs simples de la commande, jamais l\'entité (M1).');
        self::assertSame('nom traduit (nl)', $email->getContext()['shopName'] ?? null, 'Nom déjà traduit, en chaîne, dans le contexte.');
        self::assertArrayNotHasKey('reason', $email->getContext());
    }

    /**
     * @return iterable<string, array{CancellationReason}>
     */
    public static function raisonsNotifiees(): iterable
    {
        yield 'rupture de stock' => [CancellationReason::OutOfStock];
        yield 'annulation par la boutique' => [CancellationReason::Admin];
    }

    #[DataProvider('raisonsNotifiees')]
    public function testLAnnulationPourUneRaisonDeLaListeBlancheEnvoieLEmailAvecLaRaisonEnChaine(CancellationReason $raison): void
    {
        $commande = $this->commande(AppLocale::En);

        $this->abonne()->onCancelled(self::evenement($commande, [CancellationReason::CONTEXT_KEY => $raison]));

        $email = $this->seulEmail();
        self::assertSame('en', $email->getLocale());
        self::assertSame('emails/order_cancelled.html.twig', $email->getHtmlTemplate());
        self::assertSame('emails/order_cancelled.txt.twig', $email->getTextTemplate());
        self::assertSame([['brand.name', [], 'messages', 'en'], ['order_cancelled.subject', ['reference' => $commande->getReference()], 'emails', 'en']], $this->traductions);
        // Chaîne et non enum : le contexte du gabarit est sérialisé vers le worker.
        self::assertSame($raison->value, $email->getContext()['reason'] ?? null);
        self::assertEquals(OrderEmailView::fromOrder($commande), $email->getContext()['order'] ?? null, 'Vue en valeurs simples de la commande, jamais l\'entité (M1).');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function annulationsSansEmail(): iterable
    {
        yield 'abandon par le client' => [[CancellationReason::CONTEXT_KEY => CancellationReason::CustomerAbandoned]];
        yield 'commande remplacée par un nouveau checkout' => [[CancellationReason::CONTEXT_KEY => CancellationReason::Superseded]];
        yield 'sans raison' => [[]];
        yield 'raison nulle' => [[CancellationReason::CONTEXT_KEY => null]];
        yield 'raison en chaîne (pas une enum)' => [[CancellationReason::CONTEXT_KEY => 'admin']];
        yield 'raison sous une autre clé' => [['reason' => CancellationReason::Admin]];
    }

    /**
     * @param array<string, mixed> $contexte
     */
    #[DataProvider('annulationsSansEmail')]
    public function testLAnnulationHorsListeBlancheNEnvoieAucunEmail(array $contexte): void
    {
        $this->abonne()->onCancelled(self::evenement($this->commande(), $contexte));

        self::assertSame([], $this->envoyes, 'Opt-in explicite : aucun e-mail sans raison notifiée (ADR 0011 §2).');
        self::assertSame([], $this->traductions);
    }

    public function testUnSujetQuiNEstPasUneCommandeNeDeclencheAucunEmail(): void
    {
        $abonne = $this->abonne();
        $sujet = new \stdClass();

        $abonne->onShipped(self::evenement($sujet));
        $abonne->onRefunded(self::evenement($sujet));
        $abonne->onCancelled(self::evenement($sujet, [CancellationReason::CONTEXT_KEY => CancellationReason::Admin]));

        self::assertSame([], $this->envoyes);
    }

    /**
     * @return iterable<string, array{CancellationReason, bool}>
     */
    public static function listeBlanche(): iterable
    {
        yield 'abandon' => [CancellationReason::CustomerAbandoned, false];
        yield 'remplacée' => [CancellationReason::Superseded, false];
        yield 'rupture' => [CancellationReason::OutOfStock, true];
        yield 'boutique' => [CancellationReason::Admin, true];
    }

    #[DataProvider('listeBlanche')]
    public function testListeBlancheDesRaisonsNotifiees(CancellationReason $raison, bool $notifie): void
    {
        self::assertSame($notifie, $raison->notifiesCustomer());
    }

    public function testChaqueRaisonEstClasseeDansLaListeBlanche(): void
    {
        self::assertCount(\count(CancellationReason::cases()), iterator_to_array(self::listeBlanche()), 'Une nouvelle raison doit être classée (e-mail ou non) et testée.');
        self::assertSame('cancellation_reason', CancellationReason::CONTEXT_KEY);
    }
}
