<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Embeddable\ShippingAddress;
use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Commande. Le statut n'est modifiable que par le workflow « order_process » :
 * aucun setStatus() public (voir ADR 0004).
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    private const REFERENCE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 16, unique: true)]
    private string $reference;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\Column(length: 180)]
    private string $customerEmail = '';

    #[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]
    #[Assert\Valid]
    private ?ShippingAddress $shippingAddress = null;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $totalInCents = 0;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $items;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    /**
     * @param AppLocale $locale langue de la commande (e-mails de la commande), fixée une fois pour toutes (ADR 0008 §7)
     */
    public function __construct(
        #[ORM\Column(length: 5, enumType: AppLocale::class, options: ['default' => 'fr'])]
        private readonly AppLocale $locale = AppLocale::Fr,
    ) {
        $this->id = Uuid::v7();
        $this->reference = self::generateReference();
        $this->items = new ArrayCollection();
        $this->createdAt = Clock::get()->now();
        $this->updatedAt = $this->createdAt;
    }

    /** Référence lisible non séquentielle : « CMD- » + 8 caractères base 32 Crockford. */
    private static function generateReference(): string
    {
        $code = '';
        foreach (str_split(random_bytes(8)) as $byte) {
            $code .= self::REFERENCE_ALPHABET[\ord($byte) & 31];
        }

        return 'CMD-'.$code;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    /**
     * Seul point d'entrée des lignes : crée le snapshot et maintient le total.
     */
    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException("Une ligne ne peut être ajoutée qu'à une commande au statut « cart ».");
        }

        $item = OrderItem::snapshot($this, $product, $quantity);
        $this->items->add($item);
        $this->totalInCents += $item->getLineTotalInCents();

        return $item;
    }

    /**
     * Seul code qui écrit le statut et les dates d'étape (ADR 0004) : appelé uniquement par
     * App\Workflow\OrderStatusMarkingStore au moyen d'une fermeture liée à cette classe.
     */
    private function changeStatus(OrderStatus $status, \DateTimeImmutable $at): void
    {
        $this->status = $status;

        match ($status) {
            OrderStatus::Paid => $this->paidAt ??= $at,
            OrderStatus::Shipped => $this->shippedAt ??= $at,
            default => null,
        };
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getLocale(): AppLocale
    {
        return $this->locale;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function setCustomerEmail(string $customerEmail): static
    {
        $this->customerEmail = $customerEmail;

        return $this;
    }

    public function getShippingAddress(): ?ShippingAddress
    {
        // Doctrine ORM 3 hydrate un objet vide (et non null) quand les colonnes shipping_* sont NULL.
        return $this->shippingAddress?->isEmpty() ? null : $this->shippingAddress;
    }

    public function setShippingAddress(ShippingAddress $shippingAddress): static
    {
        $this->shippingAddress = $shippingAddress;

        return $this;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }
}
