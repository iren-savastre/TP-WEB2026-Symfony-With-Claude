<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\Entity\Category;
use App\Entity\ContentTranslations;
use App\Entity\Product;
use App\Story\AppStory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Yaml\Yaml;

/**
 * Traductions du catalogue de démo (ADR 0013 § 9 et § 11.1) : src/DataFixtures/catalogue_traductions.yaml
 * couvre exactement les produits et catégories d'AppStory (clés = slugs français), dans chaque langue
 * d'AppLocale hors fr (une langue ajoutée plus tard sera exigée), avec des textes valides.
 */
final class TraductionsCatalogueDemoTest extends TestCase
{
    /** Cédilles (ş, ţ) interdites : le roumain s'écrit avec la virgule souscrite (ș, ț), ADR 0010 § 2.7. */
    private const array CEDILLES = ['ş', 'Ş', 'ţ', 'Ţ'];

    private static function racine(): string
    {
        return \dirname(__DIR__, 3);
    }

    /** @return array<mixed> */
    private static function yaml(): array
    {
        $donnees = Yaml::parseFile(self::racine().'/'.AppStory::TRANSLATIONS_FILE);
        self::assertIsArray($donnees);

        return $donnees;
    }

    /** @return list<string> slugs français des produits d'AppStory (catalogue privé, lu par réflexion) */
    private static function slugsProduits(): array
    {
        $story = (new \ReflectionClass(AppStory::class))->newInstanceWithoutConstructor();
        $lignes = (new \ReflectionMethod(AppStory::class, 'catalogue'))->invoke($story);
        self::assertIsArray($lignes);

        $slugs = [];
        foreach ($lignes as $ligne) {
            self::assertIsArray($ligne);
            self::assertIsString($ligne[2]);
            $slugs[] = (new Product())->setName($ligne[2])->getSlug();
        }

        return $slugs;
    }

    /** @return list<string> slugs français des catégories d'AppStory */
    private static function slugsCategories(): array
    {
        return array_map(static fn (string $nom): string => (new Category())->setName($nom)->getSlug(), AppStory::CATEGORIES);
    }

    /**
     * Traductions telles qu'AppStory les lit (même code, par réflexion) ; textes typés « mixed » pour que le test vérifie les types réels du YAML.
     *
     * @return array{categories: array<string, array<string, array<string, string>>>, products: array<string, array<string, array<string, mixed>>>}
     */
    private static function traductionsLuesParAppStory(): array
    {
        /** @var array{categories: array<string, array<string, array<string, string>>>, products: array<string, array<string, array<string, mixed>>>} $traductions */
        $traductions = (new \ReflectionMethod(AppStory::class, 'translations'))->invoke(new AppStory(self::racine()));

        return $traductions;
    }

    public function testLeFichierSeLitEtADeuxSections(): void
    {
        $donnees = self::yaml();

        self::assertIsArray($donnees['categories'] ?? null, 'Section « categories ».');
        self::assertIsArray($donnees['products'] ?? null, 'Section « products ».');
        self::assertSame(['categories', 'products'], array_keys($donnees), 'Aucune autre section.');
    }

    public function testChaqueCategorieDAppStoryAUneEntreeEtReciproquement(): void
    {
        $donnees = self::yaml();
        self::assertIsArray($donnees['categories']);
        $attendues = self::slugsCategories();
        $presentes = array_map('strval', array_keys($donnees['categories']));
        sort($attendues);
        sort($presentes);

        self::assertSame($attendues, $presentes, 'Catégories sans traduction ou clés orphelines.');
    }

    public function testChaqueProduitDAppStoryAUneEntreeEtReciproquement(): void
    {
        $donnees = self::yaml();
        self::assertIsArray($donnees['products']);
        $attendus = self::slugsProduits();
        $presents = array_map('strval', array_keys($donnees['products']));
        self::assertCount(\count(array_unique($attendus)), $attendus, 'Slugs de produits uniques dans AppStory.');
        sort($attendus);
        sort($presents);

        self::assertSame($attendus, $presents, 'Produits sans traduction ou clés orphelines.');
    }

    public function testChaqueCategorieEstTraduiteDansChaqueLangue(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        foreach (self::traductionsLuesParAppStory()['categories'] as $slug => $traductions) {
            foreach (ContentTranslations::locales() as $langue) {
                $nom = $traductions[$langue->value]['name'] ?? null;
                self::assertIsString($nom, "Catégorie « $slug » : nom {$langue->value} manquant.");
                self::assertSame(trim($nom), $nom, "Catégorie « $slug » ({$langue->value}) : espaces en trop.");
                self::assertNotSame('', $nom, "Catégorie « $slug » ({$langue->value}) : nom vide.");
                self::assertLessThanOrEqual(100, mb_strlen($nom), "Catégorie « $slug » ({$langue->value}) : 100 caractères au plus.");
                $this->verifierTexte($nom, "catégorie « $slug » ({$langue->value})");
            }
            self::assertSame([], array_diff(array_keys($traductions), array_map(static fn ($l): string => $l->value, ContentTranslations::locales())), "Catégorie « $slug » : langue inconnue (ou fr).");

            $categorie = (new Category())->setName('Catégorie')->setTranslations($traductions);
            self::assertSame([], $categorie->getMissingTranslations(), "Catégorie « $slug » : traductions complètes après normalisation.");
            self::assertCount(0, $validateur->validateProperty($categorie, 'translations'), "Catégorie « $slug » : traductions valides.");
        }
    }

    public function testChaqueProduitEstTraduitDansChaqueLangue(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        foreach (self::traductionsLuesParAppStory()['products'] as $slug => $traductions) {
            foreach (ContentTranslations::locales() as $langue) {
                $entree = $traductions[$langue->value] ?? null;
                self::assertIsArray($entree, "Produit « $slug » : langue {$langue->value} manquante.");
                self::assertSame(['name', 'description'], array_keys($entree), "Produit « $slug » ({$langue->value}) : champs « name » puis « description », sans autre champ.");

                foreach ($entree as $champ => $texte) {
                    self::assertIsString($texte, "Produit « $slug » ({$langue->value}) : $champ doit être un texte.");
                    self::assertNotSame('', trim($texte), "Produit « $slug » ({$langue->value}) : $champ vide.");
                    self::assertSame(trim($texte), $texte, "Produit « $slug » ({$langue->value}) : $champ avec espaces en trop.");
                    $this->verifierTexte($texte, "produit « $slug » ({$langue->value}, $champ)");
                }
                $nom = $entree['name'];
                self::assertIsString($nom);
                self::assertGreaterThanOrEqual(2, mb_strlen($nom), "Produit « $slug » ({$langue->value}) : nom trop court.");
                self::assertLessThanOrEqual(150, mb_strlen($nom), "Produit « $slug » ({$langue->value}) : nom de 150 caractères au plus (order_item.product_name).");
            }

            $produit = (new Product())->setName('Produit')->setTranslations($traductions);
            self::assertSame([], $produit->getMissingTranslations(), "Produit « $slug » : traductions complètes après normalisation.");
            self::assertCount(0, $validateur->validateProperty($produit, 'translations'), "Produit « $slug » : traductions valides.");
        }
    }

    public function testLeFichierNeContientNiCedilleNiHtml(): void
    {
        $contenu = (string) file_get_contents(self::racine().'/'.AppStory::TRANSLATIONS_FILE);

        foreach (self::CEDILLES as $cedille) {
            self::assertStringNotContainsString($cedille, $contenu, "Cédille « $cedille » interdite : utiliser ș / ț (virgule souscrite).");
        }
    }

    private function verifierTexte(string $texte, string $contexte): void
    {
        self::assertStringNotContainsString('<', $texte, "$contexte : aucun HTML.");
        self::assertStringNotContainsString('>', $texte, "$contexte : aucun HTML.");
        foreach (self::CEDILLES as $cedille) {
            self::assertStringNotContainsString($cedille, $texte, "$contexte : cédille « $cedille » interdite.");
        }
    }
}
