<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement : isole le contrôleur de commande de la solution retenue.
 * Le résultat du paiement n'est jamais traité ici mais par OrderPaymentService.
 */
interface PaymentGatewayInterface
{
    /** Démarre le paiement d'une commande en attente et renvoie l'URL vers laquelle rediriger le client. */
    public function startPayment(Order $order): string;
}
