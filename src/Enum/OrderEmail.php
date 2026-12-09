<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * E-mails envoyés au client à propos de sa commande (ADR 0011 §3). La valeur est à la fois la section du
 * catalogue « emails » (objet : « <valeur>.subject ») et le nom des gabarits (emails/<valeur>.{html,txt}.twig).
 */
enum OrderEmail: string
{
    case Confirmation = 'order_confirmation';
    case Shipped = 'order_shipped';
    case Refunded = 'order_refunded';
    case Cancelled = 'order_cancelled';

    public function subjectKey(): string
    {
        return $this->value.'.subject';
    }

    public function htmlTemplate(): string
    {
        return 'emails/'.$this->value.'.html.twig';
    }

    public function textTemplate(): string
    {
        return 'emails/'.$this->value.'.txt.twig';
    }
}
