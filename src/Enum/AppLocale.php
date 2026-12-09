<?php

declare(strict_types=1);

namespace App\Enum;

/** Langues de l'interface : seule liste de référence côté PHP (ADR 0008). */
enum AppLocale: string
{
    case Fr = 'fr';
    case En = 'en';
    case Nl = 'nl';
    case Ro = 'ro';

    /** Nom de la langue dans sa propre langue (non traduit). */
    public function nativeName(): string
    {
        return match ($this) {
            self::Fr => 'Français',
            self::En => 'English',
            self::Nl => 'Nederlands',
            self::Ro => 'Română',
        };
    }

    /** @return list<string> codes de langue (fr, en, nl, ro) */
    public static function values(): array
    {
        return array_map(static fn (self $l): string => $l->value, self::cases());
    }
}
