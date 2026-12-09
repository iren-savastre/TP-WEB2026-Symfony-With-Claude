<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Données du formulaire « Ajuster le stock » (mutable : composant Form, ADR 0007). */
final class StockAdjustmentData
{
    public const int LIMIT = 1000;

    #[Assert\NotNull(message: 'catalog.stock_adjustment.quantity_required')]
    #[Assert\NotEqualTo(value: 0, message: 'catalog.stock_adjustment.not_zero')]
    #[Assert\Range(min: -self::LIMIT, max: self::LIMIT, notInRangeMessage: 'catalog.stock_adjustment.out_of_range')]
    public ?int $delta = null;
}
