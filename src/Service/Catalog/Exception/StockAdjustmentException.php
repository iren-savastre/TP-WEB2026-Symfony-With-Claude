<?php

declare(strict_types=1);

namespace App\Service\Catalog\Exception;

/** Ajustement de stock refusé (le stock résultant serait négatif). */
final class StockAdjustmentException extends \RuntimeException
{
}
