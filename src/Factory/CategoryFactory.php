<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use App\Entity\ContentTranslations;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->words(2, true),
            'position' => 0,
            // Traductions du nom (ADR 0013) : vides par défaut, le site affiche alors le français.
            'translations' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(
            static fn (array $attributes): Category => (new Category())
                ->setName($attributes['name'])
                ->setPosition($attributes['position'])
                ->setTranslations($attributes['translations']),
        );
    }

    /** Traductions complètes et reconnaissables (tests) : « <nom français> [en] »… */
    public function translated(): static
    {
        return $this->afterInstantiate(static function (Category $category): void {
            $translations = [];
            foreach (ContentTranslations::locales() as $locale) {
                $translations[$locale->value] = ['name' => $category->getName().' ['.$locale->value.']'];
            }
            $category->setTranslations($translations);
        });
    }
}
