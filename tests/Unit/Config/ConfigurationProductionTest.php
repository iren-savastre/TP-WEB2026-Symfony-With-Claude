<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Garde-fous de la configuration de production, vérifiés sur les fichiers YAML (sans kernel prod) :
 * un retrait accidentel d'une de ces clés ferait fonctionner l'application derrière le reverse proxy
 * HTTPS sans cookies « Secure », avec des limiteurs de débit aveugles ou un en-tête Host non contrôlé.
 */
final class ConfigurationProductionTest extends TestCase
{
    private const RACINE = __DIR__.'/../../../config';

    /** @return array<string, mixed> */
    private function prod(string $fichier): array
    {
        $config = Yaml::parseFile(self::RACINE.'/'.$fichier);
        self::assertIsArray($config);
        self::assertArrayHasKey('when@prod', $config, "$fichier doit avoir une section when@prod.");

        return $config['when@prod'];
    }

    public function testFrameworkProdDeclareProxysHotesEtEnTetesDeConfiance(): void
    {
        $framework = $this->prod('packages/framework.yaml')['framework'];

        self::assertArrayHasKey('trusted_proxies', $framework, 'Sans trusted_proxies, Request::isSecure() est faux derrière le proxy.');
        self::assertNotSame('', (string) $framework['trusted_proxies']);
        self::assertArrayHasKey('trusted_hosts', $framework, 'Sans trusted_hosts, un en-tête Host forgé est accepté.');
        self::assertNotEmpty($framework['trusted_hosts']);
        self::assertArrayHasKey('trusted_headers', $framework);
        foreach (['x-forwarded-for', 'x-forwarded-proto'] as $entete) {
            self::assertContains($entete, $framework['trusted_headers'], "L'en-tête $entete doit être de confiance.");
        }
    }

    public function testLesSessionsSontEnFichierSurLeVolumePartage(): void
    {
        $session = Yaml::parseFile(self::RACINE.'/packages/framework.yaml')['framework']['session'];

        self::assertSame('session.handler.native_file', $session['handler_id']);
        self::assertStringContainsString('%kernel.share_dir%', $session['save_path'], 'Sessions sur le volume persistant (survivent au redéploiement).');
    }

    public function testLeKitDInterfaceEasyAdminEstDesactiveEnProd(): void
    {
        $services = $this->prod('services.yaml');

        self::assertFalse($services['parameters']['easyadmin.ui_kit.enabled'] ?? null, 'La page /admin/_ea_ui_kit ne doit pas exister en production.');
    }

    public function testLesFixturesEtFabriquesSontExclusesDeLaProd(): void
    {
        $services = $this->prod('services.yaml')['services'];
        $exclus = $services['App\\']['exclude'] ?? [];

        foreach (['DataFixtures', 'Factory', 'Story'] as $dossier) {
            self::assertContains('../src/'.$dossier.'/', $exclus, "$dossier est en --dev : absent de l'image de production.");
        }
    }

    public function testLeJournalAdminEstEmisEnProdSansPasserParFingersCrossed(): void
    {
        $handlers = $this->prod('packages/monolog.yaml')['monolog']['handlers'];

        self::assertSame('stream', $handlers['admin']['type'], "Le journal d'audit est toujours émis (pas de fingers_crossed).");
        self::assertSame(['admin'], $handlers['admin']['channels']);
        self::assertContains('!admin', $handlers['main']['channels'], "Le canal admin ne doit pas être dupliqué dans le journal principal.");
    }
}
