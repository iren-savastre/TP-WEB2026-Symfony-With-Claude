<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Filtre `country_label` : nom d'un pays, dans la locale courante, à partir de son code ISO 3166-1 alpha-2.
 */
final class CountryExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFilter('country_label')]
    public function countryLabel(string $code, ?string $locale = null): string
    {
        if (!Countries::exists($code)) {
            return $code;
        }

        $locale ??= $this->translator->getLocale();

        return Countries::getName($code, $locale);
    }
}
