<?php

declare(strict_types=1);

namespace App\Dto\Checkout;

use App\Entity\Embeddable\ShippingAddress;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire de validation de commande (mutable : requis par le composant Form, ADR 0007).
 * Contraintes alignées sur celles de ShippingAddress.
 */
final class CheckoutData
{
    /** Pays de livraison proposés (livraison offerte). */
    public const array DELIVERY_COUNTRIES = ['FR', 'BE', 'LU', 'NL'];

    #[Assert\NotBlank(message: 'Le nom du destinataire est obligatoire.')]
    #[Assert\Length(max: 150)]
    public string $fullName = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\NotBlank(message: "L'adresse est obligatoire.")]
    #[Assert\Length(max: 255)]
    public string $street = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\Length(max: 255)]
    public ?string $streetComplement = null {
        set(?string $value) => null === $value || '' === trim($value) ? null : trim($value);
    }

    #[Assert\NotBlank(message: 'Le code postal est obligatoire.')]
    #[Assert\Length(max: 10)]
    public string $postalCode = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\NotBlank(message: 'La ville est obligatoire.')]
    #[Assert\Length(max: 100)]
    public string $city = '' {
        set(?string $value) => trim($value ?? '');
    }

    #[Assert\NotBlank(message: 'Le pays est obligatoire.')]
    #[Assert\Country]
    #[Assert\Choice(choices: self::DELIVERY_COUNTRIES, message: 'Nous ne livrons pas dans ce pays.')]
    public string $countryCode = 'FR' {
        set(?string $value) => strtoupper(trim($value ?? ''));
    }

    /** Total TTC affiché au client, en centimes : contrôlé contre le total recalculé (ADR 0006). */
    #[Assert\PositiveOrZero]
    public int $expectedTotalInCents = 0 {
        set(int|string|null $value) => (int) $value;
    }

    public function toShippingAddress(): ShippingAddress
    {
        return new ShippingAddress($this->fullName, $this->street, $this->streetComplement, $this->postalCode, $this->city, $this->countryCode);
    }

    /** Pré-remplit depuis une adresse précédente. */
    public function prefill(ShippingAddress $address): void
    {
        $this->fullName = $address->getFullName();
        $this->street = $address->getStreet();
        $this->streetComplement = $address->getStreetComplement();
        $this->postalCode = $address->getPostalCode();
        $this->city = $address->getCity();
        if (\in_array($address->getCountryCode(), self::DELIVERY_COUNTRIES, true)) {
            $this->countryCode = $address->getCountryCode();
        }
    }
}
