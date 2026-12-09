<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use App\Enum\InstrumentFamily;
use App\Enum\ProductSort;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de requête du catalogue (?famille=…&categorie=…&tri=…&page=…).
 */
final readonly class CatalogQuery
{
    public function __construct(
        public ?InstrumentFamily $famille = null,
        #[Assert\Length(max: 120)]
        #[Assert\Regex(pattern: '/^[a-z0-9-]+$/', message: 'catalog.category.invalid')]
        public ?string $categorie = null,
        public ProductSort $tri = ProductSort::Newest,
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(10000)]
        public int $page = 1,
    ) {
    }

    /**
     * Paramètres à reporter dans les liens (filtres et tri, hors page).
     *
     * @return array<string, string>
     */
    public function toRouteParams(): array
    {
        return array_filter([
            'famille' => $this->famille?->value,
            'categorie' => $this->categorie,
            'tri' => ProductSort::Newest === $this->tri ? null : $this->tri->value,
        ], static fn (?string $v): bool => null !== $v && '' !== $v);
    }
}
