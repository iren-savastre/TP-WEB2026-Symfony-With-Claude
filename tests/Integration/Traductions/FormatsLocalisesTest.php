<?php

declare(strict_types=1);

namespace App\Tests\Integration\Traductions;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

/**
 * Dates, prix et pays rendus par Twig dans la locale courante, y compris hors requête (LocaleSwitcher, ADR 0008 §6).
 */
final class FormatsLocalisesTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, ?string, string, string, string}> [langue, date et heure (null : issue du traducteur), date courte, prix, pays]
     */
    public static function rendus(): iterable
    {
        yield 'fr' => ['fr', '08/12/2026 à 14:43', '08/12/2026 14:43', "1\u{202F}234,56\u{00A0}€", 'Pays-Bas'];
        yield 'en' => ['en', '08/12/2026 at 14:43', '08/12/2026 14:43', '€1,234.56', 'Netherlands'];
        yield 'nl' => ['nl', '08-12-2026 om 14:43', '08-12-2026 14:43', "€\u{00A0}1.234,56", 'Nederland'];
        // Le texte de `format.datetime` en roumain relève de la relecture : on compare au traducteur (voir le test).
        yield 'ro' => ['ro', null, '08.12.2026 14:43', "1.234,56\u{00A0}€", 'Țările de Jos'];
    }

    #[DataProvider('rendus')]
    public function testDatesPrixEtPaysSuiventLaLocale(string $locale, ?string $datetime, string $court, string $prix, string $pays): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);
        $switcher = self::getContainer()->get(LocaleSwitcher::class);
        $gabarit = $twig->createTemplate(
            "{{ d|date('format.datetime'|trans) }}|{{ d|date('format.datetime_short'|trans) }}|{{ 123456|price }}|{{ 'NL'|country_label }}",
        );

        $rendu = $switcher->runWithLocale($locale, static fn (): string => $gabarit->render(['d' => new \DateTimeImmutable('2026-12-08 14:43:00')]));

        if (null === $datetime) {
            $format = self::getContainer()->get('translator')->trans('format.datetime', [], 'messages', $locale);
            $datetime = (new \DateTimeImmutable('2026-12-08 14:43:00'))->format($format);
            self::assertStringContainsString('08.12.2026', $datetime);
            self::assertStringContainsString('14:43', $datetime);
        }

        self::assertSame(implode('|', [$datetime, $court, $prix, $pays]), $rendu);
    }
}
