<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ContentTranslations;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\ProductCondition;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Prix en centimes (int, TTC). Tous les attributs peuvent être surchargés.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(),
            'family' => self::faker()->randomElement(InstrumentFamily::cases()),
            'name' => 'Produit '.self::faker()->unique()->numerify('####'),
            'description' => self::faker()->paragraph(),
            'priceInCents' => self::faker()->numberBetween(990, 500_000),
            'stock' => self::faker()->numberBetween(0, 20),
            'active' => true,
            'brand' => null,
            'yearOfManufacture' => null,
            'condition' => ProductCondition::New,
            'imageFilename' => null,
            // Traductions du contenu (ADR 0013) : vides par défaut, le site affiche alors le français.
            'translations' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(
            static fn (array $a): Product => (new Product())
                ->setCategory($a['category'])
                ->setFamily($a['family'])
                ->setName($a['name'])
                ->setDescription($a['description'])
                ->setPriceInCents($a['priceInCents'])
                ->setStock($a['stock'])
                ->setActive($a['active'])
                ->setBrand($a['brand'])
                ->setYearOfManufacture($a['yearOfManufacture'])
                ->setCondition($a['condition'])
                ->setImageFilename($a['imageFilename'])
                ->setTranslations($a['translations']),
        );
    }

    /**
     * Traductions complètes et reconnaissables (tests) : « <nom français> [en] », « <description> [nl] »…
     */
    public function translated(): static
    {
        return $this->afterInstantiate(static function (Product $product): void {
            $translations = [];
            foreach (ContentTranslations::locales() as $locale) {
                $translations[$locale->value] = [
                    'name' => $product->getName().' ['.$locale->value.']',
                    'description' => $product->getDescription().' ['.$locale->value.']',
                ];
            }
            $product->setTranslations($translations);
        });
    }
}
