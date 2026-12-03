<?php

declare(strict_types=1);

namespace App\Service\Security;

/**
 * Levée quand l'unicité de l'e-mail est violée en base (course entre deux inscriptions).
 */
final class EmailAlreadyUsedException extends \RuntimeException
{
}
