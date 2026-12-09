<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\AppLocale;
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
 * des enums affichées a sa traduction dans les catalogues français, anglais et néerlandais (ADR 0008, §8).
 */
final class EnumsTraduisiblesTest extends TestCase
{
    private const CATALOGUE_FR = __DIR__.'/../../../translations/messages+intl-icu.fr.yaml';

    /**
     * @return iterable<string, array{class-string<\BackedEnum&TranslatableInterface>, string, string}>
     */
    public static function enums(): iterable
    {
        foreach (AppLocale::values() as $locale) {
            yield "OrderStatus $locale" => [OrderStatus::class, 'order_status', $locale];
            yield "ProductCondition $locale" => [ProductCondition::class, 'product_condition', $locale];
            yield "InstrumentFamily $locale" => [InstrumentFamily::class, 'instrument_family', $locale];
            yield "ProductSort $locale" => [ProductSort::class, 'product_sort', $locale];
        }
    }

    /**
     * @param class-string<\BackedEnum&TranslatableInterface> $enum
     */
    #[DataProvider('enums')]
    public function testChaqueCasADonneUneCleDansChaqueCatalogue(string $enum, string $segment, string $locale): void
    {
        $catalogue = Yaml::parseFile(__DIR__.'/../../../translations/messages+intl-icu.'.$locale.'.yaml');
        self::assertIsArray($catalogue);
        $cles = $catalogue['enum'][$segment] ?? null;
        self::assertIsArray($cles, "La section enum.$segment est absente du catalogue $locale.");

        $valeurs = array_map(static fn (\BackedEnum $cas): string => (string) $cas->value, $enum::cases());
        foreach ($valeurs as $valeur) {
            self::assertArrayHasKey($valeur, $cles, "Clé enum.$segment.$valeur manquante ($locale).");
            self::assertNotSame('', trim((string) $cles[$valeur]));
        }
        self::assertEqualsCanonicalizing($valeurs, array_keys($cles), "enum.$segment ($locale) contient des clés qui ne correspondent à aucun cas.");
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
        self::assertSame('Flûtes de Pan', InstrumentFamily::PanFlute->trans($traducteur));
        self::assertSame('Prix décroissant', ProductSort::PriceDesc->trans($traducteur));
    }
}
