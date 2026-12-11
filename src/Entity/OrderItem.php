<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne de commande : archive immuable (snapshot du produit à l'achat).
 * Créée uniquement par Order::addItem() via snapshot().
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'order_item')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly Order $order,

        #[ORM\ManyToOne(targetEntity: Product::class)]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private readonly ?Product $product,

        #[ORM\Column(length: 150)]
        private readonly string $productName,

        #[ORM\Column(length: 255, nullable: true)]
        private readonly ?string $productImage,

        #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
        private readonly int $unitPriceInCents,

        #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
        #[Assert\Range(min: 1, max: 99)]
        private readonly int $quantity,
    ) {
    }

    /**
     * Copie nom, image et prix du produit au moment de l'achat.
     * Le nom est copié dans la langue de la commande, avec repli sur le français (ADR 0013 § 6, amende ADR 0003).
     */
    public static function snapshot(Order $order, Product $product, int $quantity): self
    {
        if ($quantity < 1 || $quantity > 99) {
            throw new \InvalidArgumentException('La quantité doit être comprise entre 1 et 99.');
        }

        return new self(
            $order,
            $product,
            $product->getNameIn($order->getLocale()),
            $product->getImageFilename(),
            $product->getPriceInCents(),
            $quantity,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
