<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Money;

use App\Service\Money\PriceFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceFormatterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function montants(): iterable
    {
        // Français : sortie identique à l'ancien filtre (U+202F entre les milliers, U+00A0 avant €).
        yield 'fr zéro' => ['fr', 0, "0,00\u{00A0}€"];
        yield 'fr 5 centimes' => ['fr', 5, "0,05\u{00A0}€"];
        yield 'fr 99 centimes' => ['fr', 99, "0,99\u{00A0}€"];
        yield 'fr 1 euro' => ['fr', 100, "1,00\u{00A0}€"];
        yield 'fr 19,99' => ['fr', 1999, "19,99\u{00A0}€"];
        yield 'fr 1 999 euros' => ['fr', 199900, "1\u{202F}999,00\u{00A0}€"];
        yield 'fr 1 234,56' => ['fr', 123456, "1\u{202F}234,56\u{00A0}€"];
        yield 'fr 12 345,67' => ['fr', 1234567, "12\u{202F}345,67\u{00A0}€"];
        yield 'fr un million' => ['fr', 100000000, "1\u{202F}000\u{202F}000,00\u{00A0}€"];
        yield 'fr négatif' => ['fr', -1050, "-10,50\u{00A0}€"];

        yield 'en zéro' => ['en', 0, '€0.00'];
        yield 'en 5 centimes' => ['en', 5, '€0.05'];
        yield 'en 99 centimes' => ['en', 99, '€0.99'];
        yield 'en 1 euro' => ['en', 100, '€1.00'];
        yield 'en 19,99' => ['en', 1999, '€19.99'];
        yield 'en 1 234,56' => ['en', 123456, '€1,234.56'];
        yield 'en un million' => ['en', 100000000, '€1,000,000.00'];
        yield 'en négatif' => ['en', -1050, '€-10.50'];

        yield 'nl zéro' => ['nl', 0, "€\u{00A0}0,00"];
        yield 'nl 5 centimes' => ['nl', 5, "€\u{00A0}0,05"];
        yield 'nl 99 centimes' => ['nl', 99, "€\u{00A0}0,99"];
        yield 'nl 1 euro' => ['nl', 100, "€\u{00A0}1,00"];
        yield 'nl 19,99' => ['nl', 1999, "€\u{00A0}19,99"];
        yield 'nl 1 234,56' => ['nl', 123456, "€\u{00A0}1.234,56"];
        yield 'nl un million' => ['nl', 100000000, "€\u{00A0}1.000.000,00"];
        yield 'nl négatif' => ['nl', -1050, "€\u{00A0}-10,50"];

        yield 'ro zéro' => ['ro', 0, "0,00\u{00A0}€"];
        yield 'ro 5 centimes' => ['ro', 5, "0,05\u{00A0}€"];
        yield 'ro 19,99' => ['ro', 1999, "19,99\u{00A0}€"];
        yield 'ro 999,99 (pas de séparateur de milliers)' => ['ro', 99999, "999,99\u{00A0}€"];
        yield 'ro 1 234,56' => ['ro', 123456, "1.234,56\u{00A0}€"];
        yield 'ro un million' => ['ro', 100000000, "1.000.000,00\u{00A0}€"];
        yield 'ro négatif' => ['ro', -1050, "-10,50\u{00A0}€"];

        // Sous-région : seule la langue compte.
        yield 'en_GB' => ['en_GB', 123456, '€1,234.56'];
        yield 'nl-BE' => ['nl-BE', 123456, "€\u{00A0}1.234,56"];
        yield 'ro_RO' => ['ro_RO', 123456, "1.234,56\u{00A0}€"];
        yield 'ro-MD' => ['ro-MD', 123456, "1.234,56\u{00A0}€"];
        // Langue inconnue : repli sur le français.
        yield 'de' => ['de', 123456, "1\u{202F}234,56\u{00A0}€"];
    }

    #[DataProvider('montants')]
    public function testFormateSelonLaLocalePassee(string $locale, int $centimes, string $attendu): void
    {
        self::assertSame($attendu, (new PriceFormatter())->format($centimes, $locale));
    }

    #[DataProvider('montants')]
    public function testFormateSelonLaLocaleCourante(string $locale, int $centimes, string $attendu): void
    {
        $formatter = new PriceFormatter();
        $formatter->setLocale($locale);

        self::assertSame($attendu, $formatter->format($centimes));
    }

    public function testLaLocaleParDefautEstCelleDuConstructeur(): void
    {
        self::assertSame('fr', (new PriceFormatter())->getLocale());
        self::assertSame('en', (new PriceFormatter('en'))->getLocale());
    }

    public function testLeFrancaisNUtiliseAucuneEspaceSecable(): void
    {
        $resultat = (new PriceFormatter())->format(199900, 'fr');

        self::assertStringNotContainsString(' ', $resultat);
        self::assertStringContainsString("\u{202F}", $resultat);
        self::assertStringContainsString("\u{00A0}€", $resultat);
    }
}
