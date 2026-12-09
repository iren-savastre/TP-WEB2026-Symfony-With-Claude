<?php

declare(strict_types=1);

namespace App\Dto\Email;

/**
 * Adresse de livraison d'une commande, en valeurs simples, pour les gabarits d'e-mail (voir OrderEmailView).
 */
final readonly class OrderEmailAddress
{
    /**
     * @param string $countryCode code ISO 3166-1 alpha-2, traduit dans le gabarit par le filtre `country_label`
     */
    public function __construct(
        public string $fullName,
        public string $street,
        public ?string $streetComplement,
        public string $postalCode,
        public string $city,
        public string $countryCode,
    ) {
    }
}
