<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** Décrément de stock impossible au moment du paiement : annule toute la transaction. */
final class InsufficientStockException extends \RuntimeException
{
    public function __construct(string $productName)
    {
        parent::__construct(\sprintf('Stock insuffisant pour « %s ».', $productName));
    }
}
