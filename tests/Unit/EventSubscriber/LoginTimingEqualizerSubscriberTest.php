<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\LoginTimingEqualizerSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class LoginTimingEqualizerSubscriberTest extends TestCase
{
    private function evenement(AuthenticationException$exception, string $pareFeu = 'main'): LoginFailureEvent
    {
        return new LoginFailureEvent(
            $exception,
            $this->createStub(AuthenticatorInterface::class),
            Request::create('/fr/connexion', 'POST', ['password' => 'secret-soumis']),
            null,
            $pareFeu,
        );
    }

    public function testUtilisateurInconnuDeclencheUneVerificationDeHachageFactice(): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->expects(self::once())->method('hash')->willReturn('hash-factice');
        $hasher->expects(self::exactly(2))->method('verify')
            ->with('hash-factice', 'secret-soumis')
            ->willReturn(false);
        $fabrique = $this->createMock(PasswordHasherFactoryInterface::class);
        $fabrique->expects(self::atLeastOnce())->method('getPasswordHasher')->with(User::class)->willReturn($hasher);

        $abonne = new LoginTimingEqualizerSubscriber($fabrique, new ArrayAdapter());
        // Exception enveloppée (hide_user_not_found) puis exception directe ; le hash factice n'est calculé qu'une fois.
        $abonne->onLoginFailure($this->evenement(new BadCredentialsException('x', 0, new UserNotFoundException())));
        $abonne->onLoginFailure($this->evenement(new UserNotFoundException()));
    }

    public function testMauvaisMotDePasseSurCompteExistantNeFaitRien(): void
    {
        $fabrique = $this->createMock(PasswordHasherFactoryInterface::class);
        $fabrique->expects(self::never())->method('getPasswordHasher');

        (new LoginTimingEqualizerSubscriber($fabrique, new ArrayAdapter()))->onLoginFailure($this->evenement(new BadCredentialsException()));
    }

    public function testAutrePareFeuIgnore(): void
    {
        $fabrique = $this->createMock(PasswordHasherFactoryInterface::class);
        $fabrique->expects(self::never())->method('getPasswordHasher');

        (new LoginTimingEqualizerSubscriber($fabrique, new ArrayAdapter()))->onLoginFailure($this->evenement(new UserNotFoundException(), 'api'));
    }
}
