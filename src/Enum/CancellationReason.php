<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Raison d'une annulation (transition « cancel »), transmise dans le contexte du workflow sous la clé
 * CONTEXT_KEY (ADR 0011 §2). Elle ne sert qu'à l'e-mail « annulée » : aucune colonne en base.
 */
enum CancellationReason: string
{
    public const string CONTEXT_KEY = 'cancellation_reason';

    /** Le client abandonne le paiement (OrderPaymentService::abandon()). */
    case CustomerAbandoned = 'customer_abandoned';

    /** Un nouveau checkout du même client remplace la commande en attente (CheckoutService). */
    case Superseded = 'superseded';

    /** Produit indisponible ou stock insuffisant au moment du paiement (OrderPaymentService::confirm()). */
    case OutOfStock = 'out_of_stock';

    /** Annulation par la boutique depuis le back-office (AdminOrderTransitions). */
    case Admin = 'admin';

    /** Liste blanche de l'e-mail « annulée » : le client n'est pas prévenu d'un geste qu'il vient de faire. */
    public function notifiesCustomer(): bool
    {
        return match ($this) {
            self::OutOfStock, self::Admin => true,
            self::CustomerAbandoned, self::Superseded => false,
        };
    }
}
