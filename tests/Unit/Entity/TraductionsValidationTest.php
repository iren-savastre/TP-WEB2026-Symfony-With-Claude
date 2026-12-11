<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Longueurs des traductions (ADR 0013 § 3.1) : un nom de produit traduit est copié dans
 * order_item.product_name VARCHAR(150) ; un nom plus long ferait échouer l'enregistrement de la commande.
 */
final class TraductionsValidationTest extends TestCase
{
    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    /** @return list<string> chemins des violations sur « translations » */
    private function violations(object $entite): array
    {
        $chemins = [];
        foreach ($this->validator()->validateProperty($entite, 'translations') as $violation) {
            $chemins[] = $violation->getPropertyPath();
        }

        return $chemins;
    }

    public function testNomDeProduitTraduitDe150CaracteresAccepte(): void
    {
        $produit = (new Product())->setTranslations(['ro' => ['name' => str_repeat('ă', 150), 'description' => 'Descriere.']]);

        self::assertSame([], $this->violations($produit));
    }

    public function testNomDeProduitTraduitDe151CaracteresRefuse(): void
    {
        $produit = (new Product())->setTranslations(['ro' => ['name' => str_repeat('ă', 151)]]);

        self::assertSame(['translations[ro][name]'], $this->violations($produit), 'Erreur rattachée au champ fautif.');
    }

    public function testNomDeProduitTraduitDUnCaractereRefuse(): void
    {
        $produit = (new Product())->setTranslations(['en' => ['name' => 'x']]);

        self::assertSame(['translations[en][name]'], $this->violations($produit));
    }

    public function testDescriptionTraduiteTropLongueRefusee(): void
    {
        $produit = (new Product())->setTranslations(['nl' => ['description' => str_repeat('a', 10001)]]);

        self::assertSame(['translations[nl][description]'], $this->violations($produit));
    }

    public function testNomDeCategorieTraduitDe100CaracteresAccepte(): void
    {
        self::assertSame([], $this->violations((new Category())->setTranslations(['en' => ['name' => str_repeat('a', 100)]])));
    }

    public function testNomDeCategorieTraduitDe101CaracteresRefuse(): void
    {
        $categorie = (new Category())->setTranslations(['en' => ['name' => str_repeat('a', 101)]]);

        self::assertSame(['translations[en][name]'], $this->violations($categorie));
    }
}
