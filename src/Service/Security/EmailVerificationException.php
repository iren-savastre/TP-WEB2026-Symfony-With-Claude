<?php

declare(strict_types=1);

namespace App\Service\Security;

use SymfonyCasts\Bundle\VerifyEmail\Exception\ExpiredSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\InvalidSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\WrongEmailVerifyException;

/**
 * Lien de vérification refusé. Porte une clé de NOS catalogues (domaine « messages ») : les messages du bundle,
 * non garantis dans nos quatre langues, ne sont jamais affichés (ADR 0012 §1).
 */
final class EmailVerificationException extends \RuntimeException
{
    public const string EXPIRED = 'flash.email_verification.expired';
    public const string INVALID = 'flash.email_verification.invalid';
    public const string WRONG_ACCOUNT = 'flash.email_verification.wrong_account';

    private function __construct(public readonly string $translationKey, ?\Throwable $previous = null)
    {
        parent::__construct($translationKey, 0, $previous);
    }

    public static function fromBundle(VerifyEmailExceptionInterface $e): self
    {
        return new self(match (true) {
            $e instanceof ExpiredSignatureException => self::EXPIRED,
            // Jeton calculé pour un autre identifiant ou une autre adresse : lien destiné à un autre compte.
            $e instanceof WrongEmailVerifyException => self::WRONG_ACCOUNT,
            $e instanceof InvalidSignatureException => self::INVALID,
            default => self::INVALID,
        }, $e);
    }
}
