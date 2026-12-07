<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Critères de tri du catalogue public.
 */
enum ProductSort: string
{
    case Newest = 'nouveautes';
    case PriceAsc = 'prix-croissant';
    case PriceDesc = 'prix-decroissant';

    public function label(): string
    {
        return match ($this) {
            self::Newest => 'Nouveautés',
            self::PriceAsc => 'Prix croissant',
            self::PriceDesc => 'Prix décroissant',
        };
    }
}
