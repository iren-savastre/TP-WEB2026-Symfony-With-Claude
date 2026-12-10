<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** L'adresse e-mail du compte n'est pas vérifiée : aucune commande ne peut être créée (ADR 0012 §2). */
final class EmailNotVerifiedException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('L\'adresse e-mail du compte n\'est pas vérifiée : commande impossible.');
    }
}
