<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Filtre `price` : formate un montant en centimes (int) en euros, sans float.
 */
final class PriceExtension
{
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = intdiv($abs, 100);
        $rest = $abs % 100;

        // Séparateur de milliers : espace fine insécable ; espace insécable avant « € ».
        // strrev() ne doit pas toucher au séparateur multi-octets : on inverse les groupes de chiffres seuls.
        $groups = array_map(strrev(...), str_split(strrev((string) $euros), 3));
        $intPart = implode("\u{202F}", array_reverse($groups));

        return \sprintf("%s%s,%02d\u{00A0}€", $sign, $intPart, $rest);
    }
}
