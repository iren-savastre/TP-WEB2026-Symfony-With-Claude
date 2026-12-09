<?php

declare(strict_types=1);

namespace App\Tests\Unit\Traductions;

use App\Enum\AppLocale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Parité des catalogues fr / en / nl (ADR 0008, §8, filet principal) : le repli sur le français masque
 * une clé absente en anglais ou en néerlandais, et `debug:translation` ne la signale donc pas.
 */
final class PariteCataloguesTest extends TestCase
{
    private const DOSSIER = __DIR__.'/../../../translations/';
    private const LANGUE_DE_REFERENCE = 'fr';

    /**
     * @return iterable<string, array{string, string}> [domaine, expression des paramètres]
     */
    public static function domaines(): iterable
    {
        yield 'messages (ICU)' => ['messages+intl-icu', 'icu'];
        yield 'emails (ICU)' => ['emails+intl-icu', 'icu'];
        yield 'validators (sans ICU)' => ['validators', 'twig'];
    }

    /**
     * @return iterable<string, array{string, string, string}> [domaine, type de paramètres, langue comparée]
     */
    public static function domainesParLangue(): iterable
    {
        foreach (self::domaines() as $nom => [$domaine, $type]) {
            foreach (AppLocale::values() as $locale) {
                if (self::LANGUE_DE_REFERENCE !== $locale) {
                    yield "$nom : fr / $locale" => [$domaine, $type, $locale];
                }
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}> [domaine, langue]
     */
    public static function domainesEtLangues(): iterable
    {
        foreach (self::domaines() as $nom => [$domaine]) {
            foreach (AppLocale::values() as $locale) {
                yield "$nom : $locale" => [$domaine, $locale];
            }
        }
    }

    #[DataProvider('domainesParLangue')]
    public function testMemesClesQueLeFrancais(string $domaine, string $type, string $locale): void
    {
        $reference = array_keys(self::charger($domaine, self::LANGUE_DE_REFERENCE));
        $compare = array_keys(self::charger($domaine, $locale));

        self::assertSame([], array_values(array_diff($reference, $compare)), "Clés présentes en fr mais absentes en $locale ($domaine).");
        self::assertSame([], array_values(array_diff($compare, $reference)), "Clés présentes en $locale mais absentes en fr ($domaine).");
    }

    #[DataProvider('domainesEtLangues')]
    public function testAucuneValeurVide(string $domaine, string $locale): void
    {
        foreach (self::charger($domaine, $locale) as $cle => $valeur) {
            self::assertIsString($valeur, "La valeur de « $cle » doit être une chaîne ($domaine, $locale).");
            self::assertNotSame('', trim($valeur), "La valeur de « $cle » est vide ($domaine, $locale).");
        }
    }

    #[DataProvider('domainesParLangue')]
    public function testMemesParametresQueLeFrancais(string $domaine, string $type, string $locale): void
    {
        $reference = self::charger($domaine, self::LANGUE_DE_REFERENCE);
        $compare = self::charger($domaine, $locale);

        foreach ($reference as $cle => $valeurFr) {
            if (!isset($compare[$cle])) {
                continue; // signalé par testMemesClesQueLeFrancais
            }
            self::assertSame(
                self::parametres((string) $valeurFr, $type),
                self::parametres((string) $compare[$cle], $type),
                "Les paramètres de « $cle » diffèrent entre fr et $locale ($domaine).",
            );
        }
    }

    public function testLExtracteurDeParametresIgnoreLesSousMessagesPluriels(): void
    {
        self::assertSame(['count'], self::parametres('{count, plural, one {# article} other {# articles}}', 'icu'));
        self::assertSame(['count'], self::parametres('{count, plural, one { article} other { articles}}', 'icu'));
        self::assertSame(['count', 'name'], self::parametres('{name} : {count, plural, one {# fois} other {# fois}}', 'icu'));
        self::assertSame(['limit'], self::parametres('Au moins {{ limit }} caractères.', 'twig'));
    }

    /**
     * @return array<string, mixed> clés aplaties (« a.b.c ») => valeur
     */
    private static function charger(string $domaine, string $locale): array
    {
        $fichier = self::DOSSIER.$domaine.'.'.$locale.'.yaml';
        self::assertFileExists($fichier);
        $contenu = Yaml::parseFile($fichier);
        self::assertIsArray($contenu, "$fichier doit contenir un tableau.");

        return self::aplatir($contenu);
    }

    /**
     * @param array<array-key, mixed> $tableau
     *
     * @return array<string, mixed>
     */
    private static function aplatir(array $tableau, string $prefixe = ''): array
    {
        $resultat = [];
        foreach ($tableau as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                $resultat += self::aplatir($valeur, $chemin);
            } else {
                $resultat[$chemin] = $valeur;
            }
        }

        return $resultat;
    }

    /**
     * @return list<string> noms de paramètres, triés, sans doublon
     */
    private static function parametres(string $message, string $type): array
    {
        if ('twig' === $type) {
            preg_match_all('/\{\{\s*(\w+)\s*\}\}/', $message, $trouves);
        } else {
            // Retire les sous-messages « one {…} », « other {…} » (texte pur) avant de repérer les arguments « {nom} » / « {nom, plural, … } ».
            $sansSousMessages = preg_replace('/(?:zero|one|two|few|many|other|=\d+)\s*\{[^{}]*\}/', '', $message) ?? $message;
            preg_match_all('/\{\s*(\w+)\s*[,}]/', $sansSousMessages, $trouves);
        }
        $noms = array_unique($trouves[1]);
        sort($noms);

        return $noms;
    }
}
