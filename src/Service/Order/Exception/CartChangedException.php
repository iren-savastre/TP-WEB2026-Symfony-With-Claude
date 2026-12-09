<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** Le panier ne correspond plus à ce que le client a vu (produit retiré, stock ou prix modifié). */
final class CartChangedException extends \RuntimeException
{
    /**
     * @param list<array{key: string, parameters: array<string, int|string>}> $problems clé de traduction (domaine « messages ») et
     *                                                                                  paramètres de chaque explication destinée au client
     */
    public function __construct(private readonly array $problems)
    {
        parent::__construct(implode(' ', array_column($problems, 'key')));
    }

    /** @return list<array{key: string, parameters: array<string, int|string>}> */
    public function getProblems(): array
    {
        return $this->problems;
    }
}
