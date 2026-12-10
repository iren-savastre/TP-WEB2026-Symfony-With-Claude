<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use PHPUnit\Framework\TestCase;

/**
 * Chaque photo libre versionnée (produits de démo et accueil) a sa ligne dans
 * src/DataFixtures/images/CREDITS.md, avec une page source Wikimedia Commons, un auteur et une licence :
 * l'attribution est obligatoire pour les licences CC BY et CC BY-SA.
 */
final class CreditsPhotosTest extends TestCase
{
    private const array LICENCES = ['Public domain', 'CC0', 'CC BY 3.0', 'CC BY 4.0', 'CC BY-SA 3.0', 'CC BY-SA 4.0'];

    private static function racine(): string
    {
        return \dirname(__DIR__, 3);
    }

    /**
     * @return array<string, array{source: string, auteur: string, licence: string}> lignes du tableau, indexées par le fichier
     */
    private static function lignesDeCredits(): array
    {
        $contenu = file_get_contents(self::racine().'/src/DataFixtures/images/CREDITS.md');
        self::assertIsString($contenu);

        $lignes = [];
        preg_match_all('/^\| `([^`]+)` \| (.+?) \| (.+?) \| (.+?) \|.*\|$/m', $contenu, $correspondances, \PREG_SET_ORDER);
        foreach ($correspondances as [, $fichier, $source, $auteur, $licence]) {
            $lignes[$fichier] = ['source' => $source, 'auteur' => $auteur, 'licence' => $licence];
        }

        return $lignes;
    }

    /**
     * @return list<string>
     */
    private static function photos(): array
    {
        $racine = self::racine();
        $produits = array_map('basename', glob($racine.'/src/DataFixtures/images/*.jpg') ?: []);
        $accueil = array_map(
            static fn (string $chemin): string => substr($chemin, \strlen($racine) + 1),
            glob($racine.'/assets/images/decouvrir/*.jpg') ?: [],
        );

        return [...$produits, ...$accueil];
    }

    public function testChaquePhotoVersionneeASaLigneDeCredits(): void
    {
        $lignes = self::lignesDeCredits();
        $photos = self::photos();
        self::assertNotEmpty($photos);

        foreach ($photos as $photo) {
            self::assertArrayHasKey($photo, $lignes, "Ligne de crédits manquante pour « $photo » dans CREDITS.md.");
            self::assertMatchesRegularExpression('#\(https://commons\.wikimedia\.org/wiki/File:.+\)#', $lignes[$photo]['source'], "Page Commons pour « $photo ».");
            self::assertNotSame('', trim($lignes[$photo]['auteur']), "Auteur pour « $photo ».");
            self::assertContains($lignes[$photo]['licence'], self::LICENCES, "Licence libre reconnue pour « $photo ».");
        }
    }

    public function testAucuneLigneDeCreditsNeDesigneUnFichierAbsent(): void
    {
        $photos = self::photos();

        foreach (array_keys(self::lignesDeCredits()) as $fichier) {
            self::assertContains($fichier, $photos, "« $fichier » cité dans CREDITS.md mais absent du dépôt.");
        }
    }

    public function testLesNomsDesPhotosSontEnAsciiKebabCase(): void
    {
        foreach (self::photos() as $photo) {
            self::assertMatchesRegularExpression('#^([a-z]+/)*[a-z0-9]+(-[a-z0-9]+)*\.jpg$#', $photo, "Nom ASCII en kebab-case : « $photo ».");
        }
    }
}
