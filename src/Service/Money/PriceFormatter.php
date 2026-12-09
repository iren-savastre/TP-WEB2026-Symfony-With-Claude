<?php

declare(strict_types=1);

namespace App\Service\Money;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Formate un montant en centimes (int) en euros selon la langue, en arithmétique entière uniquement
 * (aucun float, aucun NumberFormatter ; ADR 0008 §6).
 *
 * Implémente LocaleAwareInterface : la locale est suivie automatiquement par la requête (LocaleAwareListener)
 * et par LocaleSwitcher (e-mails rendus hors requête).
 *
 * Formats : fr « 1 234,56 € » (espace fine insécable U+202F entre les milliers, insécable U+00A0 avant €),
 * en « €1,234.56 », nl « € 1.234,56 » (espace insécable U+00A0 après €), ro « 1.234,56 € » (milliers « . », espace
 * insécable U+00A0 avant €). Montant négatif : signe « - » devant le montant
 * en fr et ro, et devant le chiffre (après le symbole) en en et nl.
 */
final class PriceFormatter implements LocaleAwareInterface
{
    /**
     * Séparateur de milliers, séparateur décimal, préfixe et suffixe (autour du montant, signe exclu).
     *
     * @var array<string, array{string, string, string, string}>
     */
    private const array FORMATS = [
        'fr' => ["\u{202F}", ',', '', "\u{00A0}€"],
        'en' => [',', '.', '€', ''],
        'nl' => ['.', ',', "€\u{00A0}", ''],
        'ro' => ['.', ',', '', "\u{00A0}€"],
    ];

    private const string FALLBACK = 'fr';

    private string $locale;

    public function __construct(#[Autowire('%kernel.default_locale%')] string $defaultLocale = self::FALLBACK)
    {
        $this->locale = $defaultLocale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /** @param string|null $locale locale à utiliser pour cet appel (par défaut, la locale courante) */
    public function format(int $cents, ?string $locale = null): string
    {
        [$thousands, $decimal, $prefix, $suffix] = self::FORMATS[$this->language($locale ?? $this->locale)];

        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = intdiv($abs, 100);
        $rest = $abs % 100;

        // strrev() ne doit pas toucher au séparateur (multi-octets) : on inverse les groupes de chiffres seuls.
        $groups = array_map(strrev(...), str_split(strrev((string) $euros), 3));
        $intPart = implode($thousands, array_reverse($groups));

        if ('' !== $suffix) {
            return \sprintf('%s%s%s%02d%s', $sign, $intPart, $decimal, $rest, $suffix);
        }

        return \sprintf('%s%s%s%s%02d', $prefix, $sign, $intPart, $decimal, $rest);
    }

    /** Réduit « en_GB » ou « nl-BE » à la langue (« en », « nl ») ; langue inconnue : français. */
    private function language(string $locale): string
    {
        $language = strtolower(substr($locale, 0, 2));

        return isset(self::FORMATS[$language]) ? $language : self::FALLBACK;
    }
}
