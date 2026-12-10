<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\User;
use App\Enum\AppLocale;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Envoi de l'e-mail de vérification de l'adresse (ADR 0012 §6).
 *
 * Le lien signé est construit ICI, pendant la requête HTTP (inscription ou renvoi) : il est absolu et porte l'hôte
 * de la requête, et le worker n'a aucune URL à générer (DEFAULT_URI n'intervient pas). Le message est mis en file
 * NON rendu : son contexte ne contient que des valeurs simples (chaîne, entier), jamais d'entité (ADR 0011 §8).
 * Le contenu est fixe : salutation neutre, ni prénom ni texte saisi par l'inscrit.
 *
 * Le nom de la boutique est traduit ICI dans la langue de la requête (clé « brand.name » du domaine « messages »,
 * amendement de l'ADR 0009) : chaîne simple, la même pour l'expéditeur, l'objet et le corps.
 */
final class EmailVerificationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly ClockInterface $clock,
        #[Autowire('%app.shop_email%')]
        private readonly string $shopEmail,
    ) {
    }

    /**
     * @param AppLocale $locale langue de la requête : e-mail et page de retour (paramètre « _locale » du lien)
     */
    public function send(User $user, AppLocale $locale): void
    {
        $signature = $this->verifyEmailHelper->generateSignature(
            'app_verify_email',
            $user->getId()->toRfc4122(),
            $user->getEmail(),
            ['_locale' => $locale->value],
        );

        $shopName = $this->translator->trans('brand.name', [], 'messages', $locale->value);

        $context = [
            'verificationUrl' => $signature->getSignedUrl(),
            'expiresInHours' => max(1, (int) ceil(($signature->getExpiresAt()->getTimestamp() - $this->clock->now()->getTimestamp()) / 3600)),
            'shopName' => $shopName,
        ];

        $this->assertScalaires($context);

        $this->mailer->send(
            (new TemplatedEmail())
                ->locale($locale->value)
                ->from(new Address($this->shopEmail, $shopName))
                ->to($user->getEmail())
                ->subject($this->translator->trans('email_verification.subject', ['shop_name' => $shopName], 'emails', $locale->value))
                ->htmlTemplate('emails/email_verification.html.twig')
                ->textTemplate('emails/email_verification.txt.twig')
                ->context($context),
        );
    }

    /**
     * Même contrôle que OrderMailer : jamais d'objet ni de tableau dans un message mis en file (ADR 0011 §8).
     *
     * @param array<string, mixed> $context
     */
    private function assertScalaires(array $context): void
    {
        foreach ($context as $cle => $valeur) {
            if (!\is_scalar($valeur)) {
                throw new \InvalidArgumentException(\sprintf('Le contexte d\'un e-mail ne contient que des valeurs simples : « %s » est de type %s.', $cle, get_debug_type($valeur)));
            }
        }
    }
}
