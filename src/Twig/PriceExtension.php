<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Money\PriceFormatter;
use Twig\Attribute\AsTwigFilter;

/**
 * Filtre `price` : formate un montant en centimes (int) en euros, selon la locale courante
 * (ou celle passée en argument), sans float.
 */
final class PriceExtension
{
    public function __construct(private readonly PriceFormatter $formatter)
    {
    }

    #[AsTwigFilter('price')]
    public function formatPrice(int $cents, ?string $locale = null): string
    {
        return $this->formatter->format($cents, $locale);
    }
}
