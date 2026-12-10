<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Enum\AppLocale;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Langue des pages d'erreur (étape 21) quand aucune route n'a été trouvée (ex. « /en/nexiste-pas ») : le routeur
 * échoue avant que la langue soit lue dans la route, la requête resterait donc en français. On la déduit alors du
 * préfixe d'URL, seulement s'il désigne une langue du front (AppLocale) ; sinon rien ne change (français).
 *
 * La sous-requête de rendu d'erreur est une copie de la requête principale et en garde la langue ; le
 * LocaleListener de Symfony l'applique ensuite au traducteur et au contexte du routeur (liens de la page).
 * Priorité au-dessus de l'ErrorListener de Symfony (-128), qui lance le rendu.
 */
final class ErrorPageLocaleSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 0]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->has('_locale')) {
            return;
        }

        if (1 === preg_match('#^/([a-z]{2})(?:/|$)#', $request->getPathInfo(), $matches)
            && null !== $locale = AppLocale::tryFrom($matches[1])) {
            $request->setLocale($locale->value);
        }
    }
}
