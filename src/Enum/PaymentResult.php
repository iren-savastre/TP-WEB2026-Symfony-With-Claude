<?php

declare(strict_types=1);

namespace App\Enum;

/** Issue d'une tentative de confirmation de paiement. */
enum PaymentResult: string
{
    /** Commande payée, stock décrémenté. */
    case Paid = 'paid';

    /** Produit indisponible ou stock insuffisant : la commande a été annulée. */
    case OutOfStock = 'out_of_stock';

    /** Commande déjà traitée (payée, annulée…) : rien n'a été modifié, aucun effet de bord. */
    case AlreadyProcessed = 'already_processed';
}
