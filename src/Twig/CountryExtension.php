<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Intl\Countries;
use Twig\Attribute\AsTwigFilter;

/**
 * Filtre `country_label` : nom français d'un pays à partir de son code ISO 3166-1 alpha-2.
 */
final class CountryExtension
{
    #[AsTwigFilter('country_label')]
    public function countryLabel(string $code): string
    {
        return Countries::exists($code) ? Countries::getName($code, 'fr') : $code;
    }
}
