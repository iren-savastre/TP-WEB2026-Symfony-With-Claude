<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » avec choix de la quantité.
 */
#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** UUID (RFC 4122) du produit, fixé au montage et non modifiable côté client. */
    #[LiveProp]
    public string $productId = '';

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    #[LiveProp]
    public ?string $message = null;

    #[LiveProp]
    public bool $error = false;

    private ?Product $product = null;

    public function __construct(
        private readonly CartService $cart,
        private readonly ProductRepository $productRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function mount(Product $product): void
    {
        $this->productId = $product->getId()->toRfc4122();
        $this->product = $product;
    }

    public function getProduct(): ?Product
    {
        if (null === $this->product && Uuid::isValid($this->productId)) {
            $this->product = $this->productRepository->find(Uuid::fromString($this->productId));
        }

        return $this->product;
    }

    /** Stock disponible (0 si le produit est introuvable ou inactif). */
    public function getMaxQuantity(): int
    {
        $product = $this->getProduct();

        return null !== $product && $product->isActive() ? min($product->getStock(), CartService::MAX_QUANTITY_PER_LINE) : 0;
    }

    #[LiveAction]
    public function add(): void
    {
        $product = $this->getProduct();
        $max = $this->getMaxQuantity();

        if (null === $product || $max <= 0) {
            $this->feedback($this->translator->trans('cart.add.unavailable'), true);

            return;
        }

        $quantity = max(1, min($this->quantity, $max));
        $this->quantity = $quantity;

        $before = $this->cart->getQuantities()[$this->productId] ?? 0;
        $after = $this->cart->add($product, $quantity);

        if ($after < $before + $quantity) {
            $this->feedback($this->translator->trans('cart.add.limited', ['count' => $after]), false);
        } else {
            $this->feedback($this->translator->trans('cart.add.added', ['count' => $after]), false);
        }

        $this->emit('cart:updated');
    }

    private function feedback(string $message, bool $error): void
    {
        $this->message = $message;
        $this->error = $error;
    }
}
