<?php

declare(strict_types=1);

namespace App\Service\Cart;

use App\Entity\Product;

/**
 * Ligne détaillée du panier (lecture seule). Montants en centimes.
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $lineTotalInCents,
    ) {
    }
}
