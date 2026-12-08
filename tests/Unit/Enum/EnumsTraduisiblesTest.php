<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\InstrumentFamily;
use App\Enum\OrderStatus;
use App\Enum\ProductCondition;
use App\Enum\ProductSort;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Les clés dynamiques « enum.<enum>.<valeur> » échappent à l'extraction : ce test garantit que chaque cas
 * des enums affichées a sa traduction dans le catalogue français de référence (ADR 0008, §8).
 */
final class EnumsTraduisiblesTest extends TestCase
{
    private const CATALOGUE_FR = __DIR__.'/../../../translations/messages+intl-icu.fr.yaml';

    /**
     * @return iterable<string, array{class-string<\BackedEnum&TranslatableInterface>, string}>
     */
    public static function enums(): iterable
    {
        yield 'OrderStatus' => [OrderStatus::class, 'order_status'];
        yield 'ProductCondition' => [ProductCondition::class, 'product_condition'];
        yield 'InstrumentFamily' => [InstrumentFamily::class, 'instrument_family'];
        yield 'ProductSort' => [ProductSort::class, 'product_sort'];
    }

    /**
     * @param class-string<\BackedEnum&TranslatableInterface> $enum
     */
    #[DataProvider('enums')]
    public function testChaqueCasADonneUneCleDansLeCatalogueFrancais(string $enum, string $segment): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE_FR);
        self::assertIsArray($catalogue);
        $cles = $catalogue['enum'][$segment] ?? null;
        self::assertIsArray($cles, "La section enum.$segment est absente du catalogue français.");

        $valeurs = array_map(static fn (\BackedEnum $cas): string => (string) $cas->value, $enum::cases());
        foreach ($valeurs as $valeur) {
            self::assertArrayHasKey($valeur, $cles, "Clé enum.$segment.$valeur manquante.");
            self::assertNotSame('', trim((string) $cles[$valeur]));
        }
        self::assertEqualsCanonicalizing($valeurs, array_keys($cles), "enum.$segment contient des clés qui ne correspondent à aucun cas.");
    }

    public function testLeLibelleFrancaisDesStatutsEstInchange(): void
    {
        $traducteur = new Translator('fr');
        $traducteur->addLoader('yaml', new YamlFileLoader());
        $traducteur->addResource('yaml', self::CATALOGUE_FR, 'fr', 'messages+intl-icu');

        self::assertSame('Panier', OrderStatus::Cart->trans($traducteur));
        self::assertSame('En attente de paiement', OrderStatus::PendingPayment->trans($traducteur));
        self::assertSame('Payée', OrderStatus::Paid->trans($traducteur));
        self::assertSame('Expédiée', OrderStatus::Shipped->trans($traducteur));
        self::assertSame('Annulée', OrderStatus::Cancelled->trans($traducteur));
        self::assertSame('Remboursée', OrderStatus::Refunded->trans($traducteur));
        self::assertSame('Restauré', ProductCondition::Restored->trans($traducteur));
        self::assertSame('Clarinettes', InstrumentFamily::Clarinet->trans($traducteur));
        self::assertSame('Prix décroissant', ProductSort::PriceDesc->trans($traducteur));
    }
}
