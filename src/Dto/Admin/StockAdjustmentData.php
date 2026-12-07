<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Données du formulaire « Ajuster le stock » (mutable : composant Form, ADR 0007). */
final class StockAdjustmentData
{
    public const int LIMIT = 1000;

    #[Assert\NotNull(message: 'Saisissez une quantité.')]
    #[Assert\NotEqualTo(value: 0, message: "L'ajustement ne peut pas être nul.")]
    #[Assert\Range(min: -self::LIMIT, max: self::LIMIT, notInRangeMessage: "L'ajustement doit être compris entre {{ min }} et {{ max }}.")]
    public ?int $delta = null;
}
