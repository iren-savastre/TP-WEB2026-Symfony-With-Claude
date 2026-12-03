<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Commande de démonstration.
 *
 * Les lignes passent par Order::addItem() (snapshot + total en centimes) tant que la
 * commande est au statut « cart ». L'entité n'ayant volontairement aucun setStatus()
 * (ADR 0004), le statut final et les dates sont posés ensuite par réflexion : ce
 * contournement est réservé aux fixtures et aux tests, jamais au code applicatif.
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
            'createdAt' => null,
            'paidAt' => null,
            'shippedAt' => null,
        ];
    }

    public static function address(string $fullName, string $street, string $postalCode, string $city, ?string $complement = null): ShippingAddress
    {
        return new ShippingAddress($fullName, $street, $complement, $postalCode, $city, 'FR');
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): Order {
            $order = new Order();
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

            $values = [
                'status' => $a['status'],
                'createdAt' => $a['createdAt'],
                'updatedAt' => $a['shippedAt'] ?? $a['paidAt'] ?? $a['createdAt'],
                'paidAt' => $a['paidAt'],
                'shippedAt' => $a['shippedAt'],
            ];
            foreach ($values as $property => $value) {
                if (null !== $value) {
                    (new \ReflectionProperty(Order::class, $property))->setValue($order, $value);
                }
            }

            return $order;
        });
    }
}
