<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État d'un article de collection.
 */
enum ProductCondition: string implements TranslatableInterface
{
    case New = 'new';
    case Used = 'used';
    case Restored = 'restored';

    /** Libellé traduit : clé « enum.product_condition.<valeur> » du domaine « messages ». */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.product_condition.'.$this->value, [], null, $locale);
    }
}
