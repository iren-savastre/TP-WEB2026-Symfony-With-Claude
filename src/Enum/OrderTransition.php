<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Transitions du workflow « order_process » (doit rester synchrone avec config/packages/workflow.yaml).
 */
enum OrderTransition: string
{
    case Checkout = 'checkout';
    case Pay = 'pay';
    case Ship = 'ship';
    case Cancel = 'cancel';
    case Refund = 'refund';
}
