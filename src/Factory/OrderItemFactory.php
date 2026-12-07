<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Ligne de commande : passe par Order::addItem() (snapshot figé, total mis à jour).
 * La commande doit être au statut « cart ». Pour des commandes complètes, préférer OrderFactory.
 *
 * @extends PersistentObjectFactory<OrderItem>
 */
final class OrderItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderItem::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'order' => OrderFactory::new(),
            'product' => ProductFactory::new(),
            'quantity' => self::faker()->numberBetween(1, 3),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): OrderItem {
            \assert($a['order'] instanceof Order && $a['product'] instanceof Product);

            return $a['order']->addItem($a['product'], $a['quantity']);
        });
    }
}
