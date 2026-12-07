<?php

declare(strict_types=1);

namespace App\Service\Catalog;

use App\Entity\Product;
use App\Service\Catalog\Exception\StockAdjustmentException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajustement relatif du stock par le back-office (ADR 0006) : le produit est relu sous
 * SELECT … FOR UPDATE, puis le delta est appliqué. Une écriture absolue écraserait le
 * décrément d'un paiement concurrent (mise à jour perdue).
 */
class StockAdjuster
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return int le nouveau stock
     *
     * @throws StockAdjustmentException si le stock résultant serait négatif (rien n'est modifié)
     */
    public function adjust(Product $product, int $delta): int
    {
        // Pas d'exception dans la transaction : elle fermerait l'EntityManager.
        $newStock = $this->entityManager->wrapInTransaction(function () use ($product, $delta): ?int {
            $this->entityManager->refresh($product, LockMode::PESSIMISTIC_WRITE);

            $stock = $product->getStock() + $delta;
            if ($stock < 0 || $stock > Product::STOCK_MAX) {
                return null;
            }

            $product->setStock($stock);
            $this->entityManager->flush();

            return $stock;
        });

        if (null === $newStock) {
            $message = $product->getStock() + $delta > Product::STOCK_MAX
                ? \sprintf('Ajustement de %+d impossible : le stock ne peut pas dépasser %d (%d en stock).', $delta, Product::STOCK_MAX, $product->getStock())
                : \sprintf('Stock insuffisant : %d en stock, ajustement de %d impossible.', $product->getStock(), $delta);

            throw new StockAdjustmentException($message);
        }

        return $newStock;
    }
}
