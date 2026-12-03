<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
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
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(
            static fn (array $attributes): Category => (new Category())
                ->setName($attributes['name'])
                ->setPosition($attributes['position']),
        );
    }
}
