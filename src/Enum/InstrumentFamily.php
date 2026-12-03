<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Famille d'instruments du catalogue.
 */
enum InstrumentFamily: string
{
    case Clarinet = 'clarinet';
    case Piano = 'piano';

    public function label(): string
    {
        return match ($this) {
            self::Clarinet => 'Clarinettes',
            self::Piano => 'Pianos',
        };
    }
}
