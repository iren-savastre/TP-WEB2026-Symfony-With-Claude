<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Service\Money\PriceFormatter;
use App\Twig\PriceExtension;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    public function testLeFiltreSuitLaLocaleDuFormateurEtAccepteUneLocaleExplicite(): void
    {
        $formatter = new PriceFormatter();
        $extension = new PriceExtension($formatter);

        self::assertSame("1\u{202F}234,56\u{00A0}€", $extension->formatPrice(123456));

        $formatter->setLocale('en');
        self::assertSame('€1,234.56', $extension->formatPrice(123456));
        self::assertSame("€\u{00A0}1.234,56", $extension->formatPrice(123456, 'nl'));
    }
}
