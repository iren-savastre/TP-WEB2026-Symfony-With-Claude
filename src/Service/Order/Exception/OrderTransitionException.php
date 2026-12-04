<?php

declare(strict_types=1);

namespace App\Service\Order\Exception;

/** Transition de commande refusée par le workflow (état incompatible ou garde bloquante). */
final class OrderTransitionException extends \RuntimeException
{
    /** @param list<string> $reasons messages des gardes bloquantes */
    public function __construct(string $message, private readonly array $reasons = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** @return list<string> */
    public function getReasons(): array
    {
        return $this->reasons;
    }
}
