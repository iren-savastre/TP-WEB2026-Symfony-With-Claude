<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montants(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield '5 centimes' => [5, "0,05\u{00A0}€"];
        yield '99 centimes' => [99, "0,99\u{00A0}€"];
        yield '1 euro' => [100, "1,00\u{00A0}€"];
        yield '1 999 euros' => [199900, "1\u{202F}999,00\u{00A0}€"];
        yield '12 345,67 euros' => [1234567, "12\u{202F}345,67\u{00A0}€"];
        yield 'négatif' => [-1050, "-10,50\u{00A0}€"];
    }

    #[DataProvider('montants')]
    public function testFormatePrixEnCentimesAvecEspacesInsecables(int $centimes, string $attendu): void
    {
        $resultat = (new PriceExtension())->formatPrice($centimes);

        self::assertSame($attendu, $resultat, \sprintf('Format incorrect pour %d centimes.', $centimes));
    }

    public function testLeSeparateurDeMilliersEstUneEspaceFineInsecableEtPasUneEspaceNormale(): void
    {
        $resultat = (new PriceExtension())->formatPrice(199900);

        self::assertStringNotContainsString(' ', $resultat, 'Aucune espace sécable ne doit apparaître.');
        self::assertStringContainsString("\u{202F}", $resultat, 'Espace fine insécable attendue entre les milliers.');
        self::assertStringContainsString("\u{00A0}€", $resultat, 'Espace insécable attendue avant le symbole €.');
    }
}
