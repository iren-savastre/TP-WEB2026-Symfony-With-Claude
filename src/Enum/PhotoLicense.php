<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Licences libres acceptées pour les photos de démonstration (config/photo_credits.yaml, étape 21).
 * La valeur est le libellé tel qu'écrit dans les crédits (non traduit), sauf « Public domain », traduit à l'affichage.
 */
enum PhotoLicense: string
{
    case PublicDomain = 'Public domain';
    case Cc0 = 'CC0';
    case CcBy30 = 'CC BY 3.0';
    case CcBy40 = 'CC BY 4.0';
    case CcBySa30 = 'CC BY-SA 3.0';
    case CcBySa40 = 'CC BY-SA 4.0';

    /** Texte de la licence ; aucun pour le domaine public. */
    public function url(): ?string
    {
        return match ($this) {
            self::PublicDomain => null,
            self::Cc0 => 'https://creativecommons.org/publicdomain/zero/1.0/',
            self::CcBy30 => 'https://creativecommons.org/licenses/by/3.0/',
            self::CcBy40 => 'https://creativecommons.org/licenses/by/4.0/',
            self::CcBySa30 => 'https://creativecommons.org/licenses/by-sa/3.0/',
            self::CcBySa40 => 'https://creativecommons.org/licenses/by-sa/4.0/',
        };
    }

    public function isPublicDomain(): bool
    {
        return self::PublicDomain === $this;
    }
}
