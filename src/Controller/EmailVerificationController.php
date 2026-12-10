<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\AppLocale;
use App\Service\Security\EmailVerificationException;
use App\Service\Security\EmailVerificationMailer;
use App\Service\Security\EmailVerificationResult;
use App\Service\Security\EmailVerificationThrottle;
use App\Service\Security\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Vérification de l'adresse e-mail (ADR 0012) : le lien exige d'être connecté au compte concerné et ne connecte
 * jamais personne ; le renvoi se fait depuis le compte connecté seulement.
 */
#[IsGranted('ROLE_USER')]
final class EmailVerificationController extends AbstractController
{
    public function __construct(
        private readonly EmailVerifier $emailVerifier,
        private readonly EmailVerificationMailer $emailVerificationMailer,
        private readonly EmailVerificationThrottle $throttle,
    ) {
    }

    /**
     * Cible du lien reçu par e-mail. Toujours une redirection (aucune page n'est rendue avec le jeton dans l'URL),
     * sans en-tête Referer vers les ressources de la page suivante.
     */
    #[Route('/verification-email', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $result = $this->emailVerifier->verify($request, $user);
            $this->addFlash(
                EmailVerificationResult::Verified === $result ? 'success' : 'info',
                new TranslatableMessage(EmailVerificationResult::Verified === $result ? 'flash.email_verification.verified' : 'flash.email_verification.already_verified'),
            );
        } catch (EmailVerificationException $e) {
            $this->addFlash('error', new TranslatableMessage($e->translationKey));
        }

        $response = $this->redirectToRoute('app_account');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    #[Route('/verification-email/renvoyer', name: 'app_verify_email_resend', methods: ['POST'])]
    public function resend(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('email_verification', (string) $request->request->get('_token'))) {
            $this->addFlash('error', new TranslatableMessage('flash.email_verification.session_expired'));

            return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
        }

        if ($user->isEmailVerified()) {
            $this->addFlash('info', new TranslatableMessage('flash.email_verification.already_verified'));

            return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
        }

        $retryAfter = $this->throttle->consume($user);
        if (null !== $retryAfter) {
            $this->addFlash('error', new TranslatableMessage('flash.email_verification.too_many', ['minutes' => (int) ceil($retryAfter / 60)]));

            return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
        }

        $this->emailVerificationMailer->send($user, AppLocale::tryFrom($request->getLocale()) ?? AppLocale::Fr);
        $this->addFlash('success', new TranslatableMessage('flash.email_verification.resent', ['email' => $user->getEmail()]));

        return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
    }
}
