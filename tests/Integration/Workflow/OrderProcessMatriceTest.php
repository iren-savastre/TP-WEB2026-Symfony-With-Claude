<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use App\Workflow\OrderStatusMarkingStore;

/**
 * Matrice complète : transitions activées depuis chaque statut (complète les refus unitaires).
 */
final class OrderProcessMatriceTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{OrderStatus, list<string>}>
     */
    public static function transitionsActivees(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, ['cancel', 'checkout']];
        yield 'pending_payment' => [OrderStatus::PendingPayment, ['cancel', 'pay']];
        yield 'paid' => [OrderStatus::Paid, ['refund', 'ship']];
        yield 'shipped' => [OrderStatus::Shipped, ['refund']];
        yield 'cancelled' => [OrderStatus::Cancelled, []];
        yield 'refunded' => [OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $attendues
     */
    #[DataProvider('transitionsActivees')]
    public function testSeulesLesTransitionsPrevuesSontActiveesDepuisChaqueStatut(OrderStatus $statut, array $attendues): void
    {
        self::bootKernel();
        $workflow = self::getContainer()->get('state_machine.order_process');
        \assert($workflow instanceof WorkflowInterface);

        $produit = (new Product())->setName('Clarinette')->setPriceInCents(129900)->setStock(5)->setActive(true);
        $commande = (new Order())
            ->setUser((new User())->setEmail('client@example.com'))
            ->setCustomerEmail('client@example.com')
            ->setShippingAddress(new ShippingAddress('Julien Martin', '12 rue des Lilas', null, '69003', 'Lyon', 'FR'));
        $commande->addItem($produit, 1);

        $chemins = [
            'cart' => [],
            'pending_payment' => ['pending_payment'],
            'paid' => ['pending_payment', 'paid'],
            'shipped' => ['pending_payment', 'paid', 'shipped'],
            'cancelled' => ['pending_payment', 'cancelled'],
            'refunded' => ['pending_payment', 'paid', 'refunded'],
        ];
        $store = new OrderStatusMarkingStore(new MockClock());
        foreach ($chemins[$statut->value] as $place) {
            $store->setMarking($commande, new Marking([$place => 1]));
        }

        $noms = array_map(static fn (Transition $t): string => $t->getName(), $workflow->getEnabledTransitions($commande));
        sort($noms);

        self::assertSame($attendues, $noms, \sprintf('Transitions activées depuis « %s ».', $statut->value));
    }
}
