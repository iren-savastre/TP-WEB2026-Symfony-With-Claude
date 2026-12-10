<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\Enum\PhotoCreditRemark;
use App\Enum\PhotoLicense;
use App\Service\Credits\PhotoCredit;
use App\Service\Credits\PhotoCreditCatalog;
use App\Story\AppStory;
use PHPUnit\Framework\TestCase;

/**
 * Chaque photo libre versionnée (produits de démo et accueil) est créditée : page source Wikimedia Commons,
 * auteur et licence (l'attribution est obligatoire pour les licences CC BY et CC BY-SA).
 *
 * Source unique (étape 21) : config/photo_credits.yaml, lue par PhotoCreditCatalog (page « Crédits photos »,
 * crédits de l'accueil). Ce test garantit que trois listes ne divergent jamais : les photos versionnées,
 * la source unique et src/DataFixtures/images/CREDITS.md (version lisible), ainsi que les noms de produits d'AppStory.
 */
final class CreditsPhotosTest extends TestCase
{
    private const array LICENCES = ['Public domain', 'CC0', 'CC BY 3.0', 'CC BY 4.0', 'CC BY-SA 3.0', 'CC BY-SA 4.0'];

    /** Auteur non indiqué sur Commons : null dans le YAML, cette mention dans CREDITS.md. */
    private const string AUTEUR_INCONNU_MD = 'inconnu (non indiqué sur Commons)';

    private static function racine(): string
    {
        return \dirname(__DIR__, 3);
    }

    private static function catalogue(): PhotoCreditCatalog
    {
        return new PhotoCreditCatalog(self::racine());
    }

    /**
     * @return array<string, array{source: string, auteur: string, licence: string, remarque: string}> lignes du tableau, indexées par le fichier
     */
    private static function lignesDeCredits(): array
    {
        $contenu = file_get_contents(self::racine().'/src/DataFixtures/images/CREDITS.md');
        self::assertIsString($contenu);

        $lignes = [];
        preg_match_all('/^\| `([^`]+)` \| (.+?) \| (.+?) \| (.+?) \|(.*)\|$/m', $contenu, $correspondances, \PREG_SET_ORDER);
        foreach ($correspondances as [, $fichier, $source, $auteur, $licence, $remarque]) {
            $lignes[$fichier] = ['source' => $source, 'auteur' => $auteur, 'licence' => $licence, 'remarque' => trim($remarque)];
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

    public function testLaSourceUniqueCrediteChaquePhotoVersionneeEtAucuneAutre(): void
    {
        $catalogue = self::catalogue();
        $fichiers = array_map(static fn (PhotoCredit $c): string => $c->file, $catalogue->all());

        self::assertCount(\count(array_unique($fichiers)), $fichiers, 'Aucune photo créditée deux fois dans config/photo_credits.yaml.');
        self::assertEqualsCanonicalizing(self::photos(), $fichiers, 'config/photo_credits.yaml crédite exactement les photos versionnées.');

        foreach ($catalogue->products() as $credit) {
            self::assertFileExists(self::racine().'/src/DataFixtures/images/'.$credit->file);
            self::assertFalse($credit->isHomePage());
            self::assertNull($credit->assetPath());
        }
        foreach ($catalogue->homePage() as $credit) {
            self::assertTrue($credit->isHomePage());
            self::assertNotNull($credit->assetPath(), "Photo de l'accueil servie par AssetMapper : « {$credit->file} ».");
            self::assertFileExists(self::racine().'/assets/'.$credit->assetPath());
        }
    }

    public function testCreditsMdConcordeChampParChampAvecLaSourceUnique(): void
    {
        $lignes = self::lignesDeCredits();
        $credits = self::catalogue()->all();

        self::assertCount(\count($credits), $lignes, 'Autant de lignes dans CREDITS.md que de crédits dans config/photo_credits.yaml.');

        foreach ($credits as $credit) {
            $fichier = $credit->file;
            self::assertArrayHasKey($fichier, $lignes, "« $fichier » absent de CREDITS.md.");
            $ligne = $lignes[$fichier];

            self::assertSame('['.$credit->sourceTitle.']('.$credit->sourceUrl.')', $ligne['source'], "Titre et lien Commons de « $fichier ».");
            self::assertSame($credit->author ?? self::AUTEUR_INCONNU_MD, $ligne['auteur'], "Auteur de « $fichier ».");
            self::assertSame($credit->license->value, $ligne['licence'], "Licence de « $fichier ».");

            $remarque = $ligne['remarque'];
            self::assertSame(
                PhotoCreditRemark::RelatedInstrument === $credit->remark,
                str_contains($remarque, 'instrument apparenté'),
                "Remarque « instrument apparenté » de « $fichier » : présente dans les deux fichiers ou dans aucun.",
            );
            self::assertSame(
                PhotoCreditRemark::Illustration === $credit->remark,
                str_contains($remarque, "photo d'illustration"),
                "Remarque « photo d'illustration » de « $fichier » : présente dans les deux fichiers ou dans aucun.",
            );
            if (null !== $credit->instrument) {
                self::assertStringStartsWith($credit->instrument, $remarque, "Instrument apparenté nommé pour « $fichier ».");
            }
        }
    }

    public function testLesNomsDeProduitsConcordentAvecLeCatalogueDeDemo(): void
    {
        // Le catalogue d'AppStory est privé : lu par réflexion (ni base ni factory sollicitées).
        $story = (new \ReflectionClass(AppStory::class))->newInstanceWithoutConstructor();
        $lignes = (new \ReflectionMethod(AppStory::class, 'catalogue'))->invoke($story);
        self::assertIsArray($lignes);

        $nomsParImage = [];
        foreach ($lignes as $ligne) {
            self::assertIsArray($ligne);
            if (null !== $ligne[8]) {
                $nomsParImage[$ligne[8].'.jpg'] = $ligne[2];
            }
        }

        $credits = self::catalogue()->products();
        self::assertCount(\count($nomsParImage), $credits, 'Un crédit par produit illustré du catalogue de démo.');
        foreach ($credits as $credit) {
            self::assertArrayHasKey($credit->file, $nomsParImage, "« {$credit->file} » n'illustre aucun produit d'AppStory.");
            self::assertSame($nomsParImage[$credit->file], $credit->productName, "Nom du produit illustré par « {$credit->file} ».");
        }
    }

    public function testChaqueLicenceHorsDomainePublicALienVersSonTexte(): void
    {
        foreach (PhotoLicense::cases() as $licence) {
            self::assertContains($licence->value, self::LICENCES);
            if ($licence->isPublicDomain()) {
                self::assertNull($licence->url());
            } else {
                self::assertMatchesRegularExpression('#^https://creativecommons\.org/(licenses|publicdomain)/[a-z-]+/\d\.\d/$#', (string) $licence->url());
            }
        }
    }

    public function testLeCatalogueLeveUneExceptionPourUnePhotoNonCreditee(): void
    {
        $this->expectException(\OutOfBoundsException::class);

        self::catalogue()->get('assets/images/decouvrir/inconnue.jpg');
    }
}
