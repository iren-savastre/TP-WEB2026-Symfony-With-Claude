<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AppLocale;

/**
 * Règles communes aux colonnes JSON « translations » de Product et Category (ADR 0013 § 3.1).
 *
 * Le français n'y est jamais stocké : il reste dans les colonnes « name » / « description ».
 * Ce n'est pas une entité Doctrine.
 */
final class ContentTranslations
{
    private function __construct()
    {
    }

    /**
     * Garde seulement les langues d'AppLocale autres que « fr » et les champs connus,
     * retire les espaces autour des valeurs, puis les champs vides et les langues vides ;
     * range les langues dans l'ordre d'AppLocale::cases() (JSON stable, pas d'UPDATE parasite).
     *
     * @param array<mixed> $translations
     * @param list<string> $fields       champs connus (« name », « description »…)
     *
     * @return array<string, array<string, string>>
     */
    public static function normalize(array $translations, array $fields): array
    {
        $normalized = [];
        foreach (self::locales() as $locale) {
            $entry = $translations[$locale->value] ?? null;
            if (!\is_array($entry)) {
                continue;
            }

            $values = [];
            foreach ($fields as $field) {
                $value = $entry[$field] ?? null;
                if (!\is_string($value)) {
                    continue;
                }
                $value = trim($value);
                if ('' !== $value) {
                    $values[$field] = $value;
                }
            }

            if ([] !== $values) {
                $normalized[$locale->value] = $values;
            }
        }

        return $normalized;
    }

    /**
     * Langues (hors « fr ») auxquelles il manque au moins un des champs demandés.
     *
     * @param array<string, array<string, string>> $translations
     * @param list<string>                         $fields
     *
     * @return list<AppLocale>
     */
    public static function missing(array $translations, array $fields): array
    {
        $missing = [];
        foreach (self::locales() as $locale) {
            foreach ($fields as $field) {
                if ('' === ($translations[$locale->value][$field] ?? '')) {
                    $missing[] = $locale;
                    break;
                }
            }
        }

        return $missing;
    }

    /**
     * Langues de traduction du contenu : toutes celles d'AppLocale sauf le français (référence).
     *
     * @return list<AppLocale>
     */
    public static function locales(): array
    {
        return array_values(array_filter(AppLocale::cases(), static fn (AppLocale $l): bool => AppLocale::Fr !== $l));
    }
}
