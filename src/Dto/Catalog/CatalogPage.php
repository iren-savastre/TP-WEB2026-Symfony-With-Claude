<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use App\Entity\Product;

/**
 * Résultat paginé du catalogue.
 */
final readonly class CatalogPage
{
    /**
     * @param list<Product> $products
     */
    public function __construct(
        public array $products,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }

    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
