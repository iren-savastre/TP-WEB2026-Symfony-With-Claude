<?php

declare(strict_types=1);

namespace App\Service\Security;

/** Issue d'une vérification d'adresse e-mail réussie (les échecs lèvent EmailVerificationException). */
enum EmailVerificationResult
{
    /** L'adresse vient d'être vérifiée. */
    case Verified;

    /** L'adresse l'était déjà : aucune écriture, la date d'origine est conservée. */
    case AlreadyVerified;
}
