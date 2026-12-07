<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création déterministe de données de catalogue pour les tests.
 */
trait CatalogDonneesTrait
{
    private function creerCategorie(string $nom): Category
    {
        return CategoryFactory::createOne(['name' => $nom]);
    }

    /**
     * @param array<string, mixed> $attributs
     */
    private function creerProduit(array $attributs = [], ?string $creeLe = null): Product
    {
        $attributs += [
            'category' => $this->creerCategorie('Catégorie '.uniqid()),
            'family' => InstrumentFamily::Clarinet,
            'stock' => 5,
            'active' => true,
        ];
        $produit = ProductFactory::createOne($attributs);

        if (null !== $creeLe) {
            $propriete = new \ReflectionProperty(Product::class, 'createdAt');
            $propriete->setValue($produit, new \DateTimeImmutable($creeLe));
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        return $produit;
    }
}
