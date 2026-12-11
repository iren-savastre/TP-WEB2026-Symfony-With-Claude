<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AppLocale;
use App\Repository\CategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'category')]
#[UniqueEntity(fields: ['name'], message: 'catalog.category.name_unique')]
class Category
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: 'catalog.category.name_not_blank')]
    #[Assert\Length(max: 100)]
    private string $name = '';

    #[ORM\Column(length: 120, unique: true)]
    private string $slug = '';

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(65535)]
    private int $position = 0;

    /**
     * Traductions du nom (ADR 0013) : en, nl, ro. Le français reste dans « name ».
     * Normalisées par setTranslations() : jamais de « fr », ni de champ vide, langues dans l'ordre d'AppLocale.
     *
     * @var array<string, array{name?: string}>
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\All([new Assert\Collection(
        fields: [
            'name' => new Assert\Optional([new Assert\Length(max: 100)]),
        ],
        allowExtraFields: false,
    )])]
    private array $translations = [];

    /** @var Collection<int, Product> */
    #[ORM\OneToMany(targetEntity: Product::class, mappedBy: 'category')]
    private Collection $products;

    public function __construct()
    {
        $this->products = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    /** Nom dans la langue demandée, sinon le français (ADR 0013 § 4). */
    public function getNameIn(AppLocale|string $locale): string
    {
        $code = $locale instanceof AppLocale ? $locale->value : $locale;
        $entry = $this->translations[$code] ?? null;
        $value = \is_array($entry) ? ($entry['name'] ?? null) : null;

        // Tolère une valeur non textuelle écrite en base hors de setTranslations() (audit étape 22, B1).
        return \is_string($value) && '' !== $value ? $value : $this->name;
    }

    /** @return array<string, array{name?: string}> */
    public function getTranslations(): array
    {
        return $this->translations;
    }

    /**
     * Normalise (voir ContentTranslations::normalize()) : seul le champ « name » est gardé.
     *
     * @param array<mixed> $translations
     */
    public function setTranslations(array $translations): static
    {
        /** @var array<string, array{name?: string}> $normalized */
        $normalized = ContentTranslations::normalize($translations, ['name']);
        $this->translations = $normalized;

        return $this;
    }

    /**
     * Langues (hors « fr ») dont le nom manque.
     *
     * @return list<AppLocale>
     */
    public function getMissingTranslations(): array
    {
        return ContentTranslations::missing($this->translations, ['name']);
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    /** @return Collection<int, Product> */
    public function getProducts(): Collection
    {
        return $this->products;
    }
}
