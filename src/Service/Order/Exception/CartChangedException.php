<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** Le panier ne correspond plus à ce que le client a vu (produit retiré, stock ou prix modifié). */
final class CartChangedException extends \RuntimeException
{
    /** @param list<string> $messages explications en français destinées au client */
    public function __construct(private readonly array $messages)
    {
        parent::__construct(implode(' ', $messages));
    }

    /** @return list<string> */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
