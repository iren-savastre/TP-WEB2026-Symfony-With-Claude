<?php

declare(strict_types=1);

namespace App\Tests\Integration\Traductions;

use App\Enum\AppLocale;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Les trois déclarations des langues du front doivent rester égales (ADR 0008) :
 * `AppLocale`, `framework.enabled_locales` et `app.locales` (motifs de routes et d'access_control).
 */
final class LanguesDeclareesTest extends KernelTestCase
{
    public function testAppLocaleEnabledLocalesEtParametreAppLocalesSontEgaux(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();

        $enum = AppLocale::values();
        $activees = $conteneur->getParameter('kernel.enabled_locales');
        $motif = explode('|', (string) $conteneur->getParameter('app.locales'));

        self::assertSame($enum, $activees, 'framework.enabled_locales doit égaler AppLocale::cases().');
        self::assertSame($enum, $motif, 'app.locales doit égaler AppLocale::cases().');
        self::assertContains((string) $conteneur->getParameter('kernel.default_locale'), $enum);
    }
}
