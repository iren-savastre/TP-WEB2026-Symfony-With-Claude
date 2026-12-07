<?php

declare(strict_types=1);

namespace App\Service\Catalog;

use App\Dto\Catalog\CatalogPage;
use App\Dto\Catalog\CatalogQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;

/**
 * Façade de lecture du catalogue public (filtres, tri, pagination).
 */
final readonly class CatalogService
{
    public const PER_PAGE = 12;

    public function __construct(
        private ProductRepository $products,
        private CategoryRepository $categories,
    ) {
    }

    public function search(CatalogQuery $query): CatalogPage
    {
        [$items, $total] = $this->products->searchCatalog($query, self::PER_PAGE);

        return new CatalogPage($items, $total, $query->page, self::PER_PAGE);
    }

    /** @return list<Product> */
    public function featured(int $limit = 6): array
    {
        return $this->products->findLatestActive($limit);
    }

    /** @return list<Category> */
    public function categories(): array
    {
        return $this->categories->findBy([], ['position' => 'ASC', 'name' => 'ASC']);
    }
}
