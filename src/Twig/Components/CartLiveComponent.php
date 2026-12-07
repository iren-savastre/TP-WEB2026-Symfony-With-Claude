<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\Cart\CartView;
use App\Service\CartService;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Page panier : lignes, quantités modifiables, suppression, vidage et sous-total en direct.
 */
#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /**
     * Saisies de quantité par UUID de produit (modifiables côté client, donc revalidées).
     *
     * @var array<int|string, mixed>
     */
    #[LiveProp(writable: true, onUpdated: 'onQuantitiesUpdated')]
    public array $quantities = [];

    private ?CartView $view = null;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function mount(): void
    {
        $this->syncQuantities();
    }

    public function getView(): CartView
    {
        return $this->view ??= $this->cart->buildView();
    }

    /** Réaligne les champs de saisie sur le contenu réel du panier avant chaque rendu. */
    #[PreReRender]
    public function syncQuantities(): void
    {
        $this->view = null;
        $this->quantities = $this->cart->getQuantities();
    }

    /** Applique les quantités saisies (uniquement pour les lignes déjà présentes dans le panier). */
    public function onQuantitiesUpdated(): void
    {
        $inCart = $this->cart->getQuantities();

        foreach ($this->quantities as $id => $value) {
            if (!\is_string($id) || !isset($inCart[$id])) {
                continue;
            }
            $quantity = filter_var($value, \FILTER_VALIDATE_INT);
            if (false === $quantity) {
                continue; // saisie vide ou non entière : on conserve la quantité actuelle
            }
            $this->cart->setQuantity(Uuid::fromString($id), $quantity);
        }

        $this->emit('cart:updated');
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $id = ''): void
    {
        $this->shift($id, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $id = ''): void
    {
        $this->shift($id, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $id = ''): void
    {
        if (Uuid::isValid($id)) {
            $this->cart->remove(Uuid::fromString($id));
            $this->emit('cart:updated');
        }
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->emit('cart:updated');
    }

    private function shift(string $id, int $delta): void
    {
        $current = Uuid::isValid($id) ? ($this->cart->getQuantities()[Uuid::fromString($id)->toRfc4122()] ?? null) : null;
        if (null === $current) {
            return;
        }

        $this->cart->setQuantity(Uuid::fromString($id), $current + $delta);
        $this->emit('cart:updated');
    }
}
