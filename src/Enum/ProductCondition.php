<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * État d'un article de collection.
 */
enum ProductCondition: string
{
    case New = 'new';
    case Used = 'used';
    case Restored = 'restored';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Neuf',
            self::Used => 'Occasion',
            self::Restored => 'Restauré',
        };
    }
}
