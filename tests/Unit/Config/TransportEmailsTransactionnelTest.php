<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Yaml\Yaml;

/**
 * Garde-fou de l'ADR 0011 §4 : les e-mails de commande sont mis en file dans la transaction de la transition
 * parce que le transport « async » est Doctrine sur la connexion de l'ORM. Un passage à Redis / AMQP (ou une
 * surcharge du DSN en préproduction) enverrait un e-mail pour une transaction annulée : ce test doit alors
 * échouer, et l'envoi après commit être revu.
 */
final class TransportEmailsTransactionnelTest extends TestCase
{
    private const RACINE = __DIR__.'/../../..';

    public function testLeDsnParDefautEstDoctrineSurLaConnexionDeLOrm(): void
    {
        $variables = (new Dotenv())->parse((string) file_get_contents(self::RACINE.'/.env'), '.env');

        self::assertArrayHasKey('MESSENGER_TRANSPORT_DSN', $variables);
        self::assertMatchesRegularExpression('#^doctrine://default(\?|$)#', $variables['MESSENGER_TRANSPORT_DSN'], 'Transport Doctrine sur la connexion « default » (celle de l\'ORM).');
    }

    public function testAucunAutreFichierDEnvironnementNeSurchargeLeDsn(): void
    {
        foreach (glob(self::RACINE.'/.env.*') ?: [] as $fichier) {
            if (str_ends_with($fichier, '.local') || str_ends_with($fichier, '.dist')) {
                continue; // fichiers propres au poste, non versionnés
            }
            $variables = (new Dotenv())->parse((string) file_get_contents($fichier), basename($fichier));
            self::assertArrayNotHasKey('MESSENGER_TRANSPORT_DSN', $variables, basename($fichier).' ne doit pas surcharger le transport des e-mails.');
        }
    }

    public function testLaPreproductionNeSurchargePasLeDsn(): void
    {
        $compose = (string) file_get_contents(self::RACINE.'/compose.prod.yaml');

        self::assertStringNotContainsString('MESSENGER_TRANSPORT_DSN', $compose, 'compose.prod.yaml ne doit pas remplacer le transport Doctrine.');
    }

    public function testLesEmailsSontRoutesVersLeTransportAsyncAlimenteParLeDsn(): void
    {
        $messenger = Yaml::parseFile(self::RACINE.'/config/packages/messenger.yaml')['framework']['messenger'];

        self::assertSame('async', $messenger['routing'][SendEmailMessage::class] ?? null, 'SendEmailMessage doit passer par le transport « async ».');
        $async = $messenger['transports']['async'];
        $dsn = \is_array($async) ? ($async['dsn'] ?? null) : $async;
        self::assertSame('%env(MESSENGER_TRANSPORT_DSN)%', $dsn);
    }

    public function testSeulLEnvironnementDeTestRemplaceLeTransport(): void
    {
        $config = Yaml::parseFile(self::RACINE.'/config/packages/messenger.yaml');

        foreach ($config as $section => $contenu) {
            if (!str_starts_with((string) $section, 'when@') || 'when@test' === $section) {
                continue;
            }
            self::assertArrayNotHasKey('transports', $contenu['framework']['messenger'] ?? [], $section.' ne doit pas redéfinir les transports.');
        }
        self::assertSame('in-memory://', $config['when@test']['framework']['messenger']['transports']['async'] ?? null);
    }

    public function testLaConnexionDefaultEstCelleDeLOrm(): void
    {
        $doctrine = Yaml::parseFile(self::RACINE.'/config/packages/doctrine.yaml')['doctrine'];

        self::assertArrayNotHasKey('connections', $doctrine['dbal'], 'Une seule connexion DBAL (« default ») : celle de l\'ORM et du transport.');
        self::assertArrayNotHasKey('entity_managers', $doctrine['orm'], 'Un seul EntityManager, sur la connexion « default ».');
    }
}
