<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Enum\PaymentResult;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\AdminOrderTransitions;
use App\Service\Order\Exception\OrderTransitionException;
use App\Service\Order\OrderPaymentService;
use App\Service\Order\OrderTransitions;
use App\Tests\Support\CatalogDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Qui déclenche quel e-mail de suivi (ADR 0011 §1, §2, §5). Le rendu dans chaque langue est couvert par
 * EmailsSuiviLangueTest (expédition depuis « payée », remboursement depuis « expédiée », annulation par la
 * boutique) ; la rupture au paiement par OrderPaymentServiceTest ; l'abandon par OrderPaymentServiceTest et
 * PaiementFactifTest ; le nouveau checkout par CheckoutServiceTest.
 */
final class EmailsSuiviDeclencheursTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function admin(): AdminOrderTransitions
    {
        return self::getContainer()->get(AdminOrderTransitions::class);
    }

    private function commande(OrderStatus $statut): Order
    {
        return OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com']),
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$this->creerProduit(['priceInCents' => 2500, 'stock' => 5]), 2]],
        ]);
    }

    /**
     * Gabarits HTML des e-mails en file, dans l'ordre d'envoi.
     *
     * @return list<string>
     */
    private function gabaritsEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $gabarits = [];
        foreach ($transport->getSent() as $enveloppe) {
            $message = $enveloppe->getMessage();
            if ($message instanceof SendEmailMessage) {
                $email = $message->getMessage();
                self::assertInstanceOf(TemplatedEmail::class, $email);
                $gabarits[] = (string) $email->getHtmlTemplate();
            }
        }

        return $gabarits;
    }

    public function testLeRemboursementDUneCommandePayeeNonExpedieeEnvoieLEmailRemboursee(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        $this->admin()->apply($commande, OrderTransition::Refund);

        self::assertSame(['emails/order_refunded.html.twig'], $this->gabaritsEnFile());
    }

    /**
     * @return iterable<string, array{OrderStatus, OrderTransition}>
     */
    public static function transitionsRefusees(): iterable
    {
        yield 'expédier une commande non payée' => [OrderStatus::PendingPayment, OrderTransition::Ship];
        yield 'annuler une commande payée' => [OrderStatus::Paid, OrderTransition::Cancel];
        yield 'expédier deux fois' => [OrderStatus::Shipped, OrderTransition::Ship];
        yield 'rembourser deux fois' => [OrderStatus::Refunded, OrderTransition::Refund];
        yield 'annuler une commande annulée' => [OrderStatus::Cancelled, OrderTransition::Cancel];
    }

    #[DataProvider('transitionsRefusees')]
    public function testUneTransitionRefuseeNEnvoieAucunEmail(OrderStatus $statut, OrderTransition $transition): void
    {
        $commande = $this->commande($statut);

        try {
            $this->admin()->apply($commande, $transition);
            self::fail('La transition aurait dû être refusée.');
        } catch (OrderTransitionException) {
        }

        self::assertSame([], $this->gabaritsEnFile());
    }

    public function testUnDoubleClicSurExpedierNEnvoieQuUnSeulEmail(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $this->admin()->apply($commande, OrderTransition::Ship);

        try {
            $this->admin()->apply($commande, OrderTransition::Ship);
            self::fail('La seconde expédition aurait dû être refusée.');
        } catch (OrderTransitionException) {
        }

        self::assertSame(['emails/order_shipped.html.twig'], $this->gabaritsEnFile(), 'ADR 0011 §5 : la seconde demande est refusée sans e-mail.');
    }

    public function testUneAnnulationSansRaisonNEnvoieAucunEmail(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);

        self::getContainer()->get(OrderTransitions::class)->apply($commande, OrderTransition::Cancel);

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
        self::assertSame([], $this->gabaritsEnFile(), 'Opt-in explicite : un appelant sans raison ne prévient pas le client.');
    }

    public function testLeCheckoutNEnvoieAucunEmail(): void
    {
        $commande = $this->commande(OrderStatus::Cart);

        self::getContainer()->get(OrderTransitions::class)->apply($commande, OrderTransition::Checkout);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame([], $this->gabaritsEnFile());
    }

    public function testParcoursCompletPayerExpedierRembourserEnvoieTroisEmailsDistincts(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);

        self::assertSame(PaymentResult::Paid, self::getContainer()->get(OrderPaymentService::class)->confirm($commande));
        self::assertSame(['emails/order_confirmation.html.twig'], $this->gabaritsEnFile(), 'Le paiement n\'envoie que la confirmation.');

        $this->admin()->apply($commande, OrderTransition::Ship);
        $this->admin()->apply($commande, OrderTransition::Refund);

        self::assertSame([
            'emails/order_confirmation.html.twig',
            'emails/order_shipped.html.twig',
            'emails/order_refunded.html.twig',
        ], $this->gabaritsEnFile(), 'Remboursée après expédition : deux e-mails de suivi distincts (ADR 0011 §5).');
    }
}
