<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\AppLocale;
use PHPUnit\Framework\TestCase;

/**
 * Traductions du contenu du catalogue (ADR 0013 § 3.1 et § 4) : lecture avec repli champ par champ sur le français,
 * normalisation par setTranslations(), langues manquantes signalées au back-office.
 */
final class TraductionsContenuTest extends TestCase
{
    private function produit(): Product
    {
        return (new Product())->setName('Nai de concert')->setDescription('Description française.');
    }

    public function testLaTraductionPresenteEstLue(): void
    {
        $produit = $this->produit()->setTranslations([
            'en' => ['name' => 'Concert nai', 'description' => 'English description.'],
            'ro' => ['name' => 'Nai de concert (ro)', 'description' => 'Descriere în română.'],
        ]);

        self::assertSame('Concert nai', $produit->getNameIn(AppLocale::En));
        self::assertSame('English description.', $produit->getDescriptionIn(AppLocale::En));
        self::assertSame('Nai de concert (ro)', $produit->getNameIn('ro'), 'Une chaîne (app.locale dans Twig) est acceptée.');
        self::assertSame('Descriere în română.', $produit->getDescriptionIn('ro'));
    }

    public function testUneLangueAbsenteRetombeSurLeFrancais(): void
    {
        $produit = $this->produit()->setTranslations(['en' => ['name' => 'Concert nai', 'description' => 'English.']]);

        self::assertSame('Nai de concert', $produit->getNameIn(AppLocale::Nl));
        self::assertSame('Description française.', $produit->getDescriptionIn(AppLocale::Nl));
    }

    public function testUnChampAbsentRetombeSurLeFrancaisPourCeChampSeulement(): void
    {
        $produit = $this->produit()->setTranslations(['nl' => ['name' => 'Concertnai']]);

        self::assertSame('Concertnai', $produit->getNameIn('nl'));
        self::assertSame('Description française.', $produit->getDescriptionIn('nl'), 'Repli champ par champ.');
    }

    public function testFrancaisEtLangueInconnueRenvoientLeFrancais(): void
    {
        $produit = $this->produit()->setTranslations(['en' => ['name' => 'Concert nai', 'description' => 'English.']]);

        self::assertSame('Nai de concert', $produit->getNameIn(AppLocale::Fr));
        self::assertSame('Nai de concert', $produit->getNameIn('fr'));
        self::assertSame('Nai de concert', $produit->getNameIn('de'));
        self::assertSame('Description française.', $produit->getDescriptionIn('de'));
        self::assertSame('Nai de concert', $produit->getNameIn(''));
    }

    public function testLesAccesseursFrancaisRestentInchanges(): void
    {
        $produit = $this->produit()->setTranslations(['en' => ['name' => 'Concert nai']]);

        self::assertSame('Nai de concert', $produit->getName());
        self::assertSame('Description française.', $produit->getDescription());
        self::assertSame('Nai de concert', (string) $produit);
        self::assertSame('nai-de-concert', $produit->getSlug(), 'Slug calculé sur le nom français.');
    }

    public function testSetTranslationsNormalise(): void
    {
        $produit = $this->produit()->setTranslations([
            'ro' => ['name' => '  Nai (ro)  ', 'description' => '   '],
            'fr' => ['name' => 'Jamais stocké'],
            'de' => ['name' => 'Langue inconnue'],
            'nl' => ['name' => '', 'description' => ''],
            'en' => ['description' => 'English.', 'brand' => 'Champ inconnu', 'name' => 'Concert nai'],
        ]);

        self::assertSame([
            'en' => ['name' => 'Concert nai', 'description' => 'English.'],
            'ro' => ['name' => 'Nai (ro)'],
        ], $produit->getTranslations(), 'fr, langues et champs inconnus, valeurs vides retirés ; langues dans l\'ordre d\'AppLocale ; trim().');
        self::assertSame(['en', 'ro'], array_keys($produit->getTranslations()), 'Ordre stable des langues (JSON stable).');
    }

    public function testSetTranslationsIgnoreLesValeursQuiNeSontPasDesChaines(): void
    {
        $produit = $this->produit()->setTranslations([
            'en' => ['name' => ['tableau'], 'description' => 42],
            'nl' => 'pas un tableau',
            'ro' => ['name' => null],
        ]);

        self::assertSame([], $produit->getTranslations());
    }

    public function testGetMissingTranslationsProduit(): void
    {
        $produit = $this->produit();
        self::assertSame([AppLocale::En, AppLocale::Nl, AppLocale::Ro], $produit->getMissingTranslations(), 'Aucune traduction : toutes manquent (hors fr).');

        $produit->setTranslations([
            'en' => ['name' => 'Concert nai', 'description' => 'English.'],
            'nl' => ['name' => 'Concertnai'],
        ]);
        self::assertSame([AppLocale::Nl, AppLocale::Ro], $produit->getMissingTranslations(), 'nl : description manquante ; ro : tout manque.');

        $produit->setTranslations([
            'en' => ['name' => 'a', 'description' => 'b'],
            'nl' => ['name' => 'c', 'description' => 'd'],
            'ro' => ['name' => 'e', 'description' => 'f'],
        ]);
        self::assertSame([], $produit->getMissingTranslations());
    }

    public function testCategorie(): void
    {
        $categorie = (new Category())->setName('Nais roumains')->setTranslations([
            'en' => ['name' => ' Romanian nais ', 'description' => 'Champ inconnu pour une catégorie'],
            'fr' => ['name' => 'Jamais stocké'],
            'ro' => ['name' => 'Naiuri românești'],
        ]);

        self::assertSame(['en' => ['name' => 'Romanian nais'], 'ro' => ['name' => 'Naiuri românești']], $categorie->getTranslations());
        self::assertSame('Romanian nais', $categorie->getNameIn(AppLocale::En));
        self::assertSame('Naiuri românești', $categorie->getNameIn('ro'));
        self::assertSame('Nais roumains', $categorie->getNameIn('nl'), 'Langue absente : français.');
        self::assertSame('Nais roumains', $categorie->getNameIn('fr'));
        self::assertSame('Nais roumains', $categorie->getNameIn('de'));
        self::assertSame('Nais roumains', $categorie->getName());
        self::assertSame('nais-roumains', $categorie->getSlug());
        self::assertSame([AppLocale::Nl], $categorie->getMissingTranslations());
    }

    /**
     * Audit étape 22, B1 : une valeur non textuelle écrite en base sans passer par setTranslations()
     * (SQL direct, import) ne doit pas provoquer de TypeError : la lecture retombe sur le français.
     */
    public function testUneValeurNonTextuelleEnBaseRetombeSurLeFrancais(): void
    {
        $produit = $this->produit();
        $categorie = (new Category())->setName('Nais roumains');
        $hostile = ['en' => ['name' => ['x'], 'description' => 42], 'nl' => 'pas un tableau'];
        foreach ([$produit, $categorie] as $entite) {
            (new \ReflectionProperty($entite, 'translations'))->setValue($entite, $hostile);
        }

        self::assertSame('Nai de concert', $produit->getNameIn('en'));
        self::assertSame('Description française.', $produit->getDescriptionIn('en'));
        self::assertSame('Nai de concert', $produit->getNameIn('nl'));
        self::assertSame('Nais roumains', $categorie->getNameIn('en'));
        self::assertSame('Nais roumains', $categorie->getNameIn('nl'));
    }
}
