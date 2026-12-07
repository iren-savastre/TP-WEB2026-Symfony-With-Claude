<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Atténue l'énumération de comptes par mesure du temps de réponse : quand l'e-mail est
 * inconnu, aucun hachage n'est vérifié, la réponse serait donc bien plus rapide qu'avec
 * un compte existant. On effectue ici une vérification factice au même coût.
 */
final class LoginTimingEqualizerSubscriber
{
    public function __construct(
        private readonly PasswordHasherFactoryInterface $hasherFactory,
        private readonly CacheInterface $cache,
    ) {
    }

    #[AsEventListener(event: LoginFailureEvent::class)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ('main' !== $event->getFirewallName() || !$this->isUserNotFound($event->getException())) {
            return;
        }

        $submitted = $event->getRequest()->request->get('password');
        $hasher = $this->hasherFactory->getPasswordHasher(User::class);
        // Le hash factice est mémorisé en cache (PHP-FPM ne partage rien entre requêtes) : le calculer
        // à chaque échec doublerait le temps de réponse. À purger (cache:clear) si le coût de hachage change.
        $dummyHash = $this->cache->get('login_dummy_password_hash', static fn (): string => $hasher->hash('mot-de-passe-factice-pour-egaliser-les-temps'));

        $hasher->verify($dummyHash, \is_string($submitted) ? $submitted : '');
    }

    private function isUserNotFound(?\Throwable $exception): bool
    {
        while (null !== $exception) {
            if ($exception instanceof UserNotFoundException) {
                return true;
            }
            $exception = $exception->getPrevious();
        }

        return false;
    }
}
