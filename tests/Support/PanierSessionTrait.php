<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;

/**
 * Pré-remplit et relit le panier (session) d'un client de test.
 */
trait PanierSessionTrait
{
    /**
     * @param array<string, int> $panier [uuid RFC 4122 => quantité]
     */
    private function remplirPanier(KernelBrowser $client, array $panier): void
    {
        $factory = self::getContainer()->get('session.factory');
        \assert($factory instanceof SessionFactoryInterface);
        $session = $factory->createSession();
        // Réutilise la session existante (ex. après loginUser) pour ne pas écraser l'authentification.
        $existant = $client->getCookieJar()->get($session->getName());
        if (null !== $existant) {
            $session->setId($existant->getValue());
        }
        $session->start();
        $session->set('cart', $panier);
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * @return array<string, int>
     */
    private function lirePanier(KernelBrowser $client): array
    {
        return $client->getRequest()->getSession()->get('cart', []);
    }
}
