<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Lien « Panier (n) » de l'en-tête, rafraîchi par l'événement Live « cart:updated ».
 */
#[AsLiveComponent]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->count();
    }

    /** Ne fait rien : la réception de l'événement provoque le nouveau rendu du composant. */
    #[LiveListener('cart:updated')]
    public function onCartUpdated(): void
    {
    }
}
