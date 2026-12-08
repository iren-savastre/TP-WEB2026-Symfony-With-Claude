<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** Le panier est vide : aucune commande ne peut être créée. */
final class EmptyCartException extends \RuntimeException
{
    /** Clé de traduction (domaine « messages ») du message destiné au client. */
    public const string TRANSLATION_KEY = 'flash.checkout.cart_empty';

    public function __construct()
    {
        parent::__construct(self::TRANSLATION_KEY);
    }
}
