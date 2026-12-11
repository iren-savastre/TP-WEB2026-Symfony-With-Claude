<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AppLocale;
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
    #[Assert\NotNull(message: 'catalog.product.category_required')]
    private ?Category $category = null;

    #[ORM\Column(length: 20, enumType: InstrumentFamily::class)]
    #[Assert\NotNull(message: 'catalog.product.family_required')]
    private ?InstrumentFamily $family = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'catalog.product.name_not_blank')]
    #[Assert\Length(min: 2, max: 150)]
    private string $name = '';

    #[ORM\Column(length: 170)]
    private string $slug = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'catalog.product.description_not_blank')]
    private string $description = '';

    /** Prix TTC en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\Positive(message: 'catalog.product.price_positive')]
    #[Assert\LessThanOrEqual(100_000_000)]
    private int $priceInCents = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero(message: 'catalog.product.stock_not_negative')]
    #[Assert\LessThanOrEqual(value: self::STOCK_MAX, message: 'catalog.product.stock_too_high')]
    private int $stock = 0;

    #[ORM\Column(name: 'is_active', options: ['default' => true])]
    private bool $active = true;

    /** Marque (facteur d'instruments, éditeur…). */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $brand = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true, options: ['unsigned' => true])]
    #[Assert\GreaterThanOrEqual(value: self::YEAR_MIN, message: 'catalog.product.year_too_old')]
    private ?int $yearOfManufacture = null;

    /** Colonne « item_condition » : « condition » est un mot réservé SQL. */
    #[ORM\Column(name: 'item_condition', length: 20, enumType: ProductCondition::class, options: ['default' => 'new'])]
    private ProductCondition $condition = ProductCondition::New;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], maxWidth: 4000, maxHeight: 4000)]
    private ?File $imageFile = null;

    /**
     * Traductions du contenu (ADR 0013) : en, nl, ro. Le français reste dans « name » / « description ».
     * Normalisées par setTranslations() : jamais de « fr », ni de champ vide, langues dans l'ordre d'AppLocale.
     *
     * @var array<string, array{name?: string, description?: string}>
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\All([new Assert\Collection(
        fields: [
            'name' => new Assert\Optional([new Assert\Length(min: 2, max: 150)]),
            'description' => new Assert\Optional([new Assert\Length(max: 10000)]),
        ],
        allowExtraFields: false,
    )])]
    private array $translations = [];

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
            $context->buildViolation('catalog.product.year_in_future')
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

    /** Nom dans la langue demandée, sinon le français (repli champ par champ, ADR 0013 § 4). */
    public function getNameIn(AppLocale|string $locale): string
    {
        return $this->translatedField($locale, 'name') ?? $this->name;
    }

    /** Description dans la langue demandée, sinon le français (repli champ par champ, ADR 0013 § 4). */
    public function getDescriptionIn(AppLocale|string $locale): string
    {
        return $this->translatedField($locale, 'description') ?? $this->description;
    }

    /** @return array<string, array{name?: string, description?: string}> */
    public function getTranslations(): array
    {
        return $this->translations;
    }

    /**
     * Normalise : seules les langues d'AppLocale autres que « fr » et les champs « name » / « description »
     * sont gardés, valeurs « trim() » ; champs vides puis langues vides retirés ; langues dans l'ordre d'AppLocale.
     *
     * @param array<mixed> $translations
     */
    public function setTranslations(array $translations): static
    {
        /** @var array<string, array{name?: string, description?: string}> $normalized */
        $normalized = ContentTranslations::normalize($translations, ['name', 'description']);
        $this->translations = $normalized;

        return $this;
    }

    /**
     * Langues (hors « fr ») dont le nom ou la description manque.
     *
     * @return list<AppLocale>
     */
    public function getMissingTranslations(): array
    {
        return ContentTranslations::missing($this->translations, ['name', 'description']);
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

    private function translatedField(AppLocale|string $locale, string $field): ?string
    {
        $code = $locale instanceof AppLocale ? $locale->value : $locale;
        $entry = $this->translations[$code] ?? null;
        $value = \is_array($entry) ? ($entry[$field] ?? null) : null;

        // Tolère une valeur non textuelle écrite en base hors de setTranslations() (audit étape 22, B1).
        return \is_string($value) && '' !== $value ? $value : null;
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
