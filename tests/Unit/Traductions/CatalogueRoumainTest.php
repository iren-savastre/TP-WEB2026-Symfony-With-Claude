<?php

declare(strict_types=1);

namespace App\Tests\Unit\Traductions;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Contrôles de forme des catalogues roumains (ADR 0010, §2.7) : indépendants du texte lui-même, qui est en
 * cours de relecture par l'utilisateur.
 */
final class CatalogueRoumainTest extends TestCase
{
    private const DOSSIER = __DIR__.'/../../../translations/';

    /** Formes à cédille, interdites : ş U+015F, ţ U+0163, Ş U+015E, Ţ U+0162 (le roumain exige ș ț Ș Ț, à virgule souscrite). */
    private const CEDILLES = ["\u{015F}", "\u{0163}", "\u{015E}", "\u{0162}"];

    /**
     * @return iterable<string, array{string}>
     */
    public static function fichiers(): iterable
    {
        $fichiers = glob(self::DOSSIER.'*.ro.yaml');
        self::assertNotFalse($fichiers);
        self::assertNotSame([], $fichiers, 'Aucun catalogue roumain trouvé.');
        foreach ($fichiers as $fichier) {
            yield basename($fichier) => [$fichier];
        }
    }

    #[DataProvider('fichiers')]
    public function testAucunCaractereACedille(string $fichier): void
    {
        $contenu = (string) file_get_contents($fichier);

        foreach (self::CEDILLES as $cedille) {
            self::assertStringNotContainsString(
                $cedille,
                $contenu,
                \sprintf('%s contient le caractère à cédille U+%04X : utiliser la virgule souscrite (ș ț Ș Ț).', basename($fichier), mb_ord($cedille)),
            );
        }
    }

    #[DataProvider('fichiers')]
    public function testChaqueMessagePluralADesFormesOneFewEtOther(string $fichier): void
    {
        $contenu = Yaml::parseFile($fichier);
        self::assertIsArray($contenu);

        foreach (self::aplatir($contenu) as $cle => $valeur) {
            if (!\is_string($valeur) || !str_contains($valeur, 'plural')) {
                continue;
            }
            foreach (['one', 'few', 'other'] as $categorie) {
                self::assertMatchesRegularExpression(
                    '/\b'.$categorie.'\s*\{/',
                    $valeur,
                    \sprintf('« %s » (%s) : la forme « %s » manque (le roumain a trois catégories de pluriel).', $cle, basename($fichier), $categorie),
                );
            }
        }
    }

    public function testLeControleDesPluriels(): void
    {
        $sansFew = '{count, plural, one {# articol} other {# de articole}}';

        self::assertSame(0, preg_match('/\bfew\s*\{/', $sansFew));
        self::assertSame(1, preg_match('/\bfew\s*\{/', '{count, plural, one {#} few {#} other {#}}'));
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
}
