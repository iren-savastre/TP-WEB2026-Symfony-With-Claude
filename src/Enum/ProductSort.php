<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Critères de tri du catalogue public.
 */
enum ProductSort: string implements TranslatableInterface
{
    case Newest = 'nouveautes';
    case PriceAsc = 'prix-croissant';
    case PriceDesc = 'prix-decroissant';

    /** Libellé traduit : clé « enum.product_sort.<valeur> » du domaine « messages ». */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.product_sort.'.$this->value, [], null, $locale);
    }
}
