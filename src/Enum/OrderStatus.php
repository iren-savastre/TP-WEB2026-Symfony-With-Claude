<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * États d'une commande, pilotés exclusivement par le workflow « order_process ».
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** Libellé traduit : clé « enum.order_status.<valeur> » du domaine « messages ». */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.order_status.'.$this->value, [], null, $locale);
    }
}
