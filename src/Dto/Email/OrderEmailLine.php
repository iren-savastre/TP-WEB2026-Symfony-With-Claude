<?php

declare(strict_types=1);

namespace App\Dto\Email;

/**
 * Ligne de commande figée (nom et prix copiés par OrderItem au moment de l'achat), en valeurs simples, pour les
 * gabarits d'e-mail (voir OrderEmailView). Montants en centimes.
 */
final readonly class OrderEmailLine
{
    public function __construct(
        public string $productName,
        public int $unitPriceInCents,
        public int $quantity,
        public int $lineTotalInCents,
    ) {
    }
}
