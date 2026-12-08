<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Workflow\OrderStatusMarkingStore;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Commande de démonstration.
 *
 * Les lignes passent par Order::addItem() (snapshot + total en centimes) tant que la commande est
 * au statut « cart ». Le statut demandé est ensuite atteint en rejouant le chemin du workflow par
 * OrderStatusMarkingStore (seul écrivain du statut, ADR 0004) avec une MockClock réglée sur la date
 * de chaque étape : aucun événement n'est émis (ni stock décrémenté, ni e-mail). Seules createdAt et
 * updatedAt sont posées par réflexion (date de création historique).
 *
 * Attribut « lines » : liste de [Product, quantité].
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'user' => null,
            'customerEmail' => null,
            'shippingAddress' => null,
            'lines' => [],
            'status' => OrderStatus::Cart,
            'locale' => AppLocale::Fr,
            'createdAt' => null,
            'paidAt' => null,
            'shippedAt' => null,
        ];
    }

    public static function address(string $fullName, string $street, string $postalCode, string $city, ?string $complement = null, string $countryCode = 'FR'): ShippingAddress
    {
        return new ShippingAddress($fullName, $street, $complement, $postalCode, $city, $countryCode);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): Order {
            $order = new Order($a['locale']);
            $user = $a['user'];
            if (null !== $user) {
                $order->setUser($user);
            }
            $order->setCustomerEmail($a['customerEmail'] ?? $user?->getEmail() ?? 'invite@example.com');
            if (null !== $a['shippingAddress']) {
                $order->setShippingAddress($a['shippingAddress']);
            }

            foreach ($a['lines'] as [$product, $quantity]) {
                \assert($product instanceof Product);
                $order->addItem($product, $quantity);
            }

            $createdAt = $a['createdAt'] ?? $order->getCreatedAt();
            $paidAt = $a['paidAt'] ?? $createdAt;
            $shippedAt = $a['shippedAt'] ?? $paidAt;

            // Chemin du workflow jusqu'au statut demandé, avec la date de chaque étape.
            $path = match ($a['status']) {
                OrderStatus::Cart => [],
                OrderStatus::PendingPayment => [[OrderStatus::PendingPayment, $createdAt]],
                OrderStatus::Paid => [[OrderStatus::PendingPayment, $createdAt], [OrderStatus::Paid, $paidAt]],
                OrderStatus::Shipped => [[OrderStatus::PendingPayment, $createdAt], [OrderStatus::Paid, $paidAt], [OrderStatus::Shipped, $shippedAt]],
                OrderStatus::Cancelled => [[OrderStatus::PendingPayment, $createdAt], [OrderStatus::Cancelled, $createdAt]],
                OrderStatus::Refunded => [[OrderStatus::PendingPayment, $createdAt], [OrderStatus::Paid, $paidAt], [OrderStatus::Refunded, $paidAt]],
                default => throw new \LogicException(\sprintf('Statut de démonstration non géré : %s.', get_debug_type($a['status']))),
            };
            foreach ($path as [$status, $at]) {
                (new OrderStatusMarkingStore(new MockClock($at)))->setMarking($order, new Marking([$status->value => 1]));
            }

            $values = ['createdAt' => $a['createdAt'], 'updatedAt' => null === $a['createdAt'] ? null : ($order->getShippedAt() ?? $order->getPaidAt() ?? $a['createdAt'])];
            foreach ($values as $property => $value) {
                if (null !== $value) {
                    (new \ReflectionProperty(Order::class, $property))->setValue($order, $value);
                }
            }

            return $order;
        });
    }
}
