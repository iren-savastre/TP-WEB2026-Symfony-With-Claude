<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;
use Symfony\Component\Security\Http\RememberMe\ResponseListener;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Le cookie « Rester connecté » ne doit pas suffire pour le back-office (IS_AUTHENTICATED_FULLY). */
final class AdminRememberMeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAdminConnecteParRememberMeEstRenvoyeVersLaConnexion(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();

        $handler = static::getContainer()->get('security.authenticator.remember_me_handler.main');
        self::assertInstanceOf(RememberMeHandlerInterface::class, $handler);
        $request = new Request();
        static::getContainer()->get('request_stack')->push($request);
        $handler->createRememberMeCookie($admin);
        $cookie = $request->attributes->get(ResponseListener::COOKIE_ATTR_NAME);
        self::assertNotNull($cookie);

        $client->getCookieJar()->set(new Cookie($cookie->getName(), $cookie->getValue()));
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/fr/connexion');
    }
}
