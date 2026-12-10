<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Vérification de l'adresse e-mail d'un compte à partir du lien signé reçu (ADR 0012 §5).
 */
final class EmailVerifier
{
    public function __construct(
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws EmailVerificationException lien expiré, invalide ou destiné à un autre compte
     */
    public function verify(Request $request, User $user): EmailVerificationResult
    {
        // Rejouer un lien sur un compte déjà vérifié ne fait rien : aucune écriture, la date n'est jamais réécrite.
        if ($user->isEmailVerified()) {
            return EmailVerificationResult::AlreadyVerified;
        }

        try {
            $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, $user->getId()->toRfc4122(), $user->getEmail());
        } catch (VerifyEmailExceptionInterface $e) {
            throw EmailVerificationException::fromBundle($e);
        }

        $user->markEmailVerified($this->clock->now());
        $this->entityManager->flush();

        return EmailVerificationResult::Verified;
    }
}
