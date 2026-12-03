<?php

declare(strict_types=1);

namespace App\Service\Cart;

/**
 * Vue détaillée du panier : lignes, sous-total (centimes) et messages d'ajustement.
 */
final readonly class CartView
{
    /**
     * @param list<CartLine> $lines
     * @param list<string>   $messages ajustements effectués (retraits, quantités plafonnées)
     */
    public function __construct(
        public array $lines,
        public int $subtotalInCents,
        public int $itemCount,
        public array $messages = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
