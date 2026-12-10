<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

/** Date de vérification de l'adresse e-mail (ADR 0012 §7). */
final class UserVerificationEmailTest extends TestCase
{
    public function testUnNouveauCompteNEstPasVerifie(): void
    {
        $user = (new User())->setEmail('a@example.com');

        self::assertFalse($user->isEmailVerified());
        self::assertNull($user->getEmailVerifiedAt());
    }

    public function testMarquerVerifiePoseLaDate(): void
    {
        $date = new \DateTimeImmutable('2026-12-09 10:00:00');
        $user = (new User())->setEmail('a@example.com')->markEmailVerified($date);

        self::assertTrue($user->isEmailVerified());
        self::assertSame($date, $user->getEmailVerifiedAt());
    }

    public function testMarquerVerifieNEcraseJamaisLaDateDOrigine(): void
    {
        $premiere = new \DateTimeImmutable('2026-12-09 10:00:00');
        $user = (new User())->setEmail('a@example.com')->markEmailVerified($premiere);
        $user->markEmailVerified(new \DateTimeImmutable('2026-12-10 10:00:00'));

        self::assertSame($premiere, $user->getEmailVerifiedAt());
    }

    public function testChangerDAdresseRemetLaVerificationAZero(): void
    {
        $user = (new User())->setEmail('a@example.com')->markEmailVerified(new \DateTimeImmutable());
        $user->setEmail('b@example.com');

        self::assertFalse($user->isEmailVerified());
    }

    public function testRedefinirLaMemeAdresseConserveLaVerification(): void
    {
        $user = (new User())->setEmail('a@example.com')->markEmailVerified(new \DateTimeImmutable());
        $user->setEmail('  A@Example.com ');

        self::assertTrue($user->isEmailVerified());
    }
}
