<?php

declare(strict_types=1);

namespace App\Dto\Email;

use App\Entity\Order;
use App\Entity\OrderItem;

/**
 * Vue d'une commande pour les gabarits d'e-mail (variable `order`), en valeurs simples.
 *
 * Le TemplatedEmail est mis en file NON rendu et sérialisé dans `messenger_messages` (et y reste en cas
 * d'échec) : il ne doit contenir aucune entité Doctrine, sans quoi le graphe chargé (Order → User → …) y serait
 * copié, hash du mot de passe compris (audit de sécurité de l'étape 17, M1). Cette vue ne contient que des
 * chaînes, des entiers et d'autres vues de ce dossier.
 *
 * Montants en centimes (int), formatés dans le gabarit par le filtre `price`, dans la langue de l'e-mail.
 */
final readonly class OrderEmailView
{
    /**
     * @param string               $locale langue de la commande (valeur de AppLocale)
     * @param list<OrderEmailLine> $items  lignes figées de la commande (OrderItem)
     */
    public function __construct(
        public string $reference,
        public string $customerEmail,
        public string $locale,
        public ?OrderEmailAddress $shippingAddress,
        public array $items,
        public int $totalInCents,
    ) {
    }

    public static function fromOrder(Order $order): self
    {
        $address = $order->getShippingAddress();

        return new self(
            reference: $order->getReference(),
            customerEmail: $order->getCustomerEmail(),
            locale: $order->getLocale()->value,
            shippingAddress: null === $address ? null : new OrderEmailAddress(
                fullName: $address->getFullName(),
                street: $address->getStreet(),
                streetComplement: $address->getStreetComplement(),
                postalCode: $address->getPostalCode(),
                city: $address->getCity(),
                countryCode: $address->getCountryCode(),
            ),
            items: array_values(array_map(
                static fn (OrderItem $item): OrderEmailLine => new OrderEmailLine(
                    productName: $item->getProductName(),
                    unitPriceInCents: $item->getUnitPriceInCents(),
                    quantity: $item->getQuantity(),
                    lineTotalInCents: $item->getLineTotalInCents(),
                ),
                $order->getItems()->toArray(),
            )),
            totalInCents: $order->getTotalInCents(),
        );
    }
}
