<?php

declare(strict_types=1);

namespace App\Service\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limite le nombre de soumissions du formulaire d'inscription par adresse IP.
 */
final class RegistrationThrottle
{
    public function __construct(
        #[Autowire(service: 'limiter.registration')]
        private readonly RateLimiterFactory $registrationLimiter,
    ) {
    }

    /**
     * Consomme un jeton ; retourne null si la soumission est autorisée,
     * sinon le délai d'attente conseillé en secondes.
     */
    public function consume(Request $request): ?int
    {
        $limit = $this->registrationLimiter
            ->create($request->getClientIp() ?? 'inconnue')
            ->consume();

        if ($limit->isAccepted()) {
            return null;
        }

        return max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
