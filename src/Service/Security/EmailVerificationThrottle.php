<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limite les renvois de l'e-mail de vérification, par compte (clé = UUID), ADR 0012 §4 :
 * 3 par heure (limiteur « email_verification ») ET 10 par jour (limiteur « email_verification_daily »).
 * L'e-mail envoyé à l'inscription ne passe pas par ici (il est borné par le limiteur d'inscription).
 */
final class EmailVerificationThrottle
{
    public function __construct(
        #[Autowire(service: 'limiter.email_verification')]
        private readonly RateLimiterFactory $emailVerificationLimiter,
        #[Autowire(service: 'limiter.email_verification_daily')]
        private readonly RateLimiterFactory $emailVerificationDailyLimiter,
    ) {
    }

    /**
     * Retourne null si le renvoi est autorisé (un jeton est alors consommé dans chacun des deux limiteurs),
     * sinon le délai d'attente conseillé en secondes (la plus longue des attentes).
     *
     * Aucun jeton n'est consommé quand l'un des limiteurs refuse : on « regarde » d'abord les jetons restants
     * avec consume(0) (qui n'ajoute aucune requête à la fenêtre), puis on ne consomme que si les deux en ont.
     */
    public function consume(User $user): ?int
    {
        $key = $user->getId()->toRfc4122();
        $limiters = [
            $this->emailVerificationLimiter->create($key),
            $this->emailVerificationDailyLimiter->create($key),
        ];

        $epuises = array_filter($limiters, static fn ($limiter): bool => 0 === $limiter->consume(0)->getRemainingTokens());

        if ([] === $epuises) {
            // Course possible entre l'examen et la consommation : on retient alors la plus longue attente.
            $epuises = $limiters;
        }

        $attente = null;
        foreach ($epuises as $limiter) {
            $limit = $limiter->consume();
            if ($limit->isAccepted()) {
                continue;
            }
            $attente = max($attente ?? 1, $limit->getRetryAfter()->getTimestamp() - time());
        }

        return $attente;
    }
}
