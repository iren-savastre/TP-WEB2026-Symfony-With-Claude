<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Famille d'instruments du catalogue.
 */
enum InstrumentFamily: string implements TranslatableInterface
{
    case PanFlute = 'pan_flute';
    case Bucium = 'bucium';

    /** Libellé traduit : clé « enum.instrument_family.<valeur> » du domaine « messages ». */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.instrument_family.'.$this->value, [], null, $locale);
    }
}
