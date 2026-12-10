<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Liens de vérification d'adresse e-mail (ADR 0012) : lien valide, périmé ou falsifié, et e-mails mis en file.
 * À utiliser dans un KernelTestCase ou un WebTestCase (conteneur de test).
 */
trait LiensVerificationEmailTrait
{
    /** Lien valide (24 h) tel que le construit le service d'envoi, pour l'identifiant et l'adresse actuels du compte. */
    private function lienValide(User $user, string $locale = 'fr'): string
    {
        return self::getContainer()->get(VerifyEmailHelperInterface::class)
            ->generateSignature('app_verify_email', $user->getId()->toRfc4122(), $user->getEmail(), ['_locale' => $locale])
            ->getSignedUrl();
    }

    /**
     * Lien dont la signature est VALIDE mais dont l'échéance est dépassée : le jeton est repris d'un lien valide,
     * « expires » est ramené dans le passé, et le tout est re-signé avec la même clé que l'application.
     */
    private function lienPerime(User $user, string $locale = 'fr'): string
    {
        parse_str((string) parse_url($this->lienValide($user, $locale), \PHP_URL_QUERY), $requete);
        $passe = time() - 3600;

        $uri = self::getContainer()->get('router')->generate('app_verify_email', [
            '_locale' => $locale,
            'token' => $requete['token'],
            'expires' => $passe,
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        return self::getContainer()->get('symfonycasts.verify_email.uri_signer')->sign($uri, $passe);
    }

    /** Lien valide dont le jeton a été modifié après la signature. */
    private function lienAltere(User $user): string
    {
        $lien = $this->lienValide($user);

        return str_replace('token=', 'token=x', $lien);
    }

    /**
     * @return list<TemplatedEmail> e-mails de vérification (non rendus) mis en file
     */
    private function emailsVerificationEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        $emails = [];
        foreach ($transport->getSent() as $enveloppe) {
            $message = $enveloppe->getMessage();
            if ($message instanceof SendEmailMessage && $message->getMessage() instanceof TemplatedEmail
                && 'emails/email_verification.html.twig' === $message->getMessage()->getHtmlTemplate()) {
                $emails[] = $message->getMessage();
            }
        }

        return $emails;
    }
}
