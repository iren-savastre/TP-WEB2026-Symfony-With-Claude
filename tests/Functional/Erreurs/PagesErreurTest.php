<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erreurs;

use App\Enum\AppLocale;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pages d'erreur personnalisées (étape 21) : 404 et 403 dans la mise en page de la boutique, 500 (et autres codes)
 * dans un gabarit minimal ; message traduit dans la langue de la page, liens vers l'accueil et le catalogue,
 * aucun détail technique.
 *
 * Ces pages ne s'affichent qu'en mode non debug (sinon Symfony montre sa page d'exception) : client créé avec
 * « debug » à false. Piège : un noyau non debug ne vérifie pas la fraîcheur de son cache ; après une modification
 * de code ou de gabarit, vider var/cache/test avant de relancer ces tests.
 */
final class PagesErreurTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    /** Marques de la page d'exception de Symfony ou d'un détail technique, interdites dans une page d'erreur. */
    private const array TRACES_INTERDITES = ['Oops! An Error Occurred', 'Stack Trace', 'Exception', 'Symfony\\', 'App\\', '.php', 'SQLSTATE'];

    /** @return iterable<string, array{string}> */
    public static function langues(): iterable
    {
        foreach (AppLocale::values() as $langue) {
            yield $langue => [$langue];
        }
    }

    private static function clientNonDebug(): KernelBrowser
    {
        return static::createClient(['debug' => false]);
    }

    private function traduire(string $cle, string $langue): string
    {
        return self::getContainer()->get(TranslatorInterface::class)->trans($cle, [], 'messages', $langue);
    }

    /** Fait échouer le prochain contrôleur de la requête principale avec l'exception donnée (erreur provoquée). */
    private function echouerAuControleur(\Throwable $exception): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(
            KernelEvents::CONTROLLER,
            static function (ControllerEvent $event) use ($exception): void {
                if ($event->isMainRequest()) {
                    throw $exception;
                }
            },
        );
    }

    private function assertPagePersonnalisee(KernelBrowser $client, Crawler $crawler, string $langue, string $cle): void
    {
        self::assertSame($langue, $crawler->filter('html')->attr('lang'), 'Page dans la langue attendue.');
        self::assertCount(1, $crawler->filter('main .error-page'), 'Page d\'erreur de la boutique, pas celle de Symfony.');
        self::assertSame($this->traduire('error.'.$cle.'.title', $langue), trim($crawler->filter('main h1')->text()), 'Titre traduit.');
        self::assertStringContainsString($this->traduire('error.'.$cle.'.text', $langue), $crawler->filter('main')->text(), 'Message traduit.');

        $liens = $crawler->filter('main .error-links a')->each(static fn (Crawler $a): string => (string) $a->attr('href'));
        self::assertSame(['/'.$langue, '/'.$langue.'/catalogue'], $liens, 'Liens vers l\'accueil et le catalogue dans la langue de la page.');

        $html = (string) $client->getResponse()->getContent();
        foreach (self::TRACES_INTERDITES as $trace) {
            self::assertStringNotContainsString($trace, $html, "Aucun détail technique (« $trace »).");
        }
    }

    #[DataProvider('langues')]
    public function testUneRouteInconnueDonneLa404DansLaLangueDuPrefixe(string $langue): void
    {
        $client = self::clientNonDebug();
        $crawler = $client->request('GET', '/'.$langue.'/nexiste-pas');

        self::assertResponseStatusCodeSame(404);
        $this->assertPagePersonnalisee($client, $crawler, $langue, 'not_found');
        self::assertCount(1, $crawler->filter('header nav[aria-label] a[hreflang="'.$langue.'"]'), 'Mise en page de la boutique (sélecteur de langue).');
    }

    public function testUneUrlSansLangueDuFrontDonneLa404EnFrancais(): void
    {
        $client = self::clientNonDebug();

        foreach (['/nexiste-pas', '/de/catalogue', '/english/catalogue'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
            $this->assertPagePersonnalisee($client, $crawler, 'fr', 'not_found');
        }
    }

    #[DataProvider('langues')]
    public function testUnProduitInexistantDonneLa404DansLaLangueDeLaPage(string $langue): void
    {
        $client = self::clientNonDebug();
        $crawler = $client->request('GET', '/'.$langue.'/catalogue/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
        $this->assertPagePersonnalisee($client, $crawler, $langue, 'not_found');
        self::assertStringNotContainsString('not found by', (string) $client->getResponse()->getContent(), 'Message de l\'exception non affiché.');
    }

    public function testLa404DUneCommandeDAutruiNeRevelePasSonExistence(): void
    {
        $client = self::clientNonDebug();
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$this->creerProduit(['name' => 'Nai '.uniqid(), 'priceInCents' => 89000]), 1]],
        ]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/fr/mon-compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(404);
        $this->assertPagePersonnalisee($client, $crawler, 'fr', 'not_found');
        $pageCommandeDAutrui = $crawler->filter('main')->html();

        $crawler = $client->request('GET', '/fr/mon-compte/commandes/'.Uuid::v7()->toRfc4122());
        self::assertResponseStatusCodeSame(404);
        self::assertSame($crawler->filter('main')->html(), $pageCommandeDAutrui, 'Même page pour une commande d\'autrui et une commande inexistante (ADR 0005).');
    }

    public function testUnClientSurLeBackOfficeObtientLa403EnFrancais(): void
    {
        $client = self::clientNonDebug();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
        $this->assertPagePersonnalisee($client, $crawler, 'fr', 'forbidden');
    }

    #[DataProvider('langues')]
    public function testUne403SurLeFrontEstDansLaLangueDeLaPage(string $langue): void
    {
        $client = self::clientNonDebug();
        $this->echouerAuControleur(new AccessDeniedHttpException('Détail interne à ne pas afficher.'));

        $crawler = $client->request('GET', '/'.$langue.'/panier');

        self::assertResponseStatusCodeSame(403);
        $this->assertPagePersonnalisee($client, $crawler, $langue, 'forbidden');
        self::assertStringNotContainsString('Détail interne', (string) $client->getResponse()->getContent());
    }

    #[DataProvider('langues')]
    public function testUne500AfficheLaPageMinimaleSansDetailTechnique(string $langue): void
    {
        $client = self::clientNonDebug();
        $this->echouerAuControleur(new \RuntimeException('SQLSTATE[HY000] : détail interne secret.'));

        $crawler = $client->request('GET', '/'.$langue.'/panier');

        self::assertResponseStatusCodeSame(500);
        $this->assertPagePersonnalisee($client, $crawler, $langue, 'generic');
        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('secret', $html, 'Message de l\'exception non affiché.');
        self::assertCount(0, $crawler->filter('[data-controller]'), 'Gabarit minimal : aucun composant Live ni contrôleur Stimulus.');
        self::assertCount(0, $crawler->filter('script'), 'Gabarit minimal : aucun JavaScript.');
        self::assertCount(0, $crawler->filter('nav'), 'Gabarit minimal : ni navigation ni sélecteur de langue.');
    }

    /**
     * Dans le back-office, EasyAdmin affiche sa propre page d'erreur (dans sa mise en page, en français) au lieu de
     * celle de la boutique : accepté (étape 21), tant qu'aucun détail technique n'y figure.
     */
    public function testUne500DansLeBackOfficeResteEnFrancaisSansDetailTechnique(): void
    {
        $client = self::clientNonDebug();
        $client->loginUser(UserFactory::new()->admin()->create());
        $this->echouerAuControleur(new \RuntimeException('SQLSTATE[HY000] : panne simulée.'));

        $crawler = $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(500);
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        $html = (string) $client->getResponse()->getContent();
        foreach (['panne simulée', 'Stack Trace', 'RuntimeException', 'SQLSTATE', '.php'] as $trace) {
            self::assertStringNotContainsString($trace, $html, "Aucun détail technique (« $trace »).");
        }
    }
}
