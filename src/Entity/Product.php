<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InstrumentFamily;
use App\Enum\ProductCondition;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_catalogue', columns: ['is_active', 'family'])]
#[ORM\Index(name: 'idx_product_slug', columns: ['slug'])]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product
{
    public const YEAR_MIN = 1700;
    public const STOCK_MAX = 1_000_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: "La catégorie est obligatoire.")]
    private ?Category $category = null;

    #[ORM\Column(length: 20, enumType: InstrumentFamily::class)]
    #[Assert\NotNull(message: "La famille est obligatoire.")]
    private ?InstrumentFamily $family = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: "Le nom est obligatoire.")]
    #[Assert\Length(min: 2, max: 150)]
    private string $name = '';

    #[ORM\Column(length: 170)]
    private string $slug = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: "La description est obligatoire.")]
    private string $description = '';

    /** Prix TTC en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\Positive(message: "Le prix doit être strictement positif.")]
    #[Assert\LessThanOrEqual(100_000_000)]
    private int $priceInCents = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero(message: "Le stock ne peut pas être négatif.")]
    #[Assert\LessThanOrEqual(value: self::STOCK_MAX, message: "Le stock ne peut pas dépasser {{ compared_value }}.")]
    private int $stock = 0;

    #[ORM\Column(name: 'is_active', options: ['default' => true])]
    private bool $active = true;

    /** Marque (facteur d'instruments, éditeur…). */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $brand = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true, options: ['unsigned' => true])]
    #[Assert\GreaterThanOrEqual(value: self::YEAR_MIN, message: "L'année de fabrication doit être postérieure ou égale à {{ compared_value }}.")]
    private ?int $yearOfManufacture = null;

    /** Colonne « item_condition » : « condition » est un mot réservé SQL. */
    #[ORM\Column(name: 'item_condition', length: 20, enumType: ProductCondition::class, options: ['default' => 'new'])]
    private ProductCondition $condition = ProductCondition::New;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], maxWidth: 4000, maxHeight: 4000)]
    private ?File $imageFile = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = Clock::get()->now();
        $this->updatedAt = $this->createdAt;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    #[Assert\Callback]
    public function validateYearOfManufacture(ExecutionContextInterface $context): void
    {
        if (null !== $this->yearOfManufacture && $this->yearOfManufacture > (int) Clock::get()->now()->format('Y')) {
            $context->buildViolation("L'année de fabrication ne peut pas être dans le futur.")
                ->atPath('yearOfManufacture')
                ->addViolation();
        }
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getFamily(): ?InstrumentFamily
    {
        return $this->family;
    }

    public function setFamily(InstrumentFamily $family): static
    {
        $this->family = $family;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        $this->slug = (new AsciiSlugger())->slug($name)->lower()->toString();

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    public function getYearOfManufacture(): ?int
    {
        return $this->yearOfManufacture;
    }

    public function setYearOfManufacture(?int $yearOfManufacture): static
    {
        $this->yearOfManufacture = $yearOfManufacture;

        return $this;
    }

    public function getCondition(): ProductCondition
    {
        return $this->condition;
    }

    public function setCondition(ProductCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Sans modification d'une propriété mappée, Doctrine ne détecte aucun changement
     * et Vich ne déclenche pas l'envoi : on force donc la mise à jour de « updatedAt ».
     */
    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = Clock::get()->now();
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
