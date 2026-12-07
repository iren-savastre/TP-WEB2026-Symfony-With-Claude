<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adresse de livraison figée dans la commande (colonnes « shipping_* »).
 */
#[ORM\Embeddable]
final class ShippingAddress
{
    public function __construct(
        #[ORM\Column(length: 150, nullable: true)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 150)]
        private readonly string $fullName,

        #[ORM\Column(length: 255, nullable: true)]
        #[Assert\NotBlank]
        private readonly string $street,

        #[ORM\Column(length: 255, nullable: true)]
        private readonly ?string $streetComplement,

        #[ORM\Column(length: 10, nullable: true)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 10)]
        private readonly string $postalCode,

        #[ORM\Column(length: 100, nullable: true)]
        #[Assert\NotBlank]
        private readonly string $city,

        #[ORM\Column(length: 2, nullable: true, options: ['fixed' => true])]
        #[Assert\Country]
        private readonly string $countryCode,
    ) {
    }

    /**
     * Vrai si l'embeddable a été hydraté depuis des colonnes toutes NULL (commande sans adresse) :
     * Doctrine ORM 3 crée alors un objet aux propriétés non initialisées au lieu de null.
     */
    public function isEmpty(): bool
    {
        return !(new \ReflectionProperty($this, 'fullName'))->isInitialized($this);
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function getStreet(): string
    {
        return $this->street;
    }

    public function getStreetComplement(): ?string
    {
        return $this->streetComplement;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }
}
