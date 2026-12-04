<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\Checkout\CheckoutData;
use App\Entity\Embeddable\ShippingAddress;
use PHPUnit\Framework\TestCase;

final class CheckoutDataTest extends TestCase
{
    public function testLesChampsTexteSontNettoyes(): void
    {
        $donnees = new CheckoutData();
        $donnees->fullName = '  Julien Martin ';
        $donnees->street = ' 12 rue des Lilas  ';
        $donnees->postalCode = ' 69003 ';
        $donnees->city = "\tLyon ";

        self::assertSame('Julien Martin', $donnees->fullName);
        self::assertSame('12 rue des Lilas', $donnees->street);
        self::assertSame('69003', $donnees->postalCode);
        self::assertSame('Lyon', $donnees->city);
    }

    public function testLePaysEstNormaliseEnMajuscules(): void
    {
        $donnees = new CheckoutData();
        $donnees->countryCode = ' be ';

        self::assertSame('BE', $donnees->countryCode);
    }

    public function testLeComplementVideOuBlancDevientNull(): void
    {
        $donnees = new CheckoutData();

        $donnees->streetComplement = '   ';
        self::assertNull($donnees->streetComplement);

        $donnees->streetComplement = '';
        self::assertNull($donnees->streetComplement);

        $donnees->streetComplement = ' Bâtiment B ';
        self::assertSame('Bâtiment B', $donnees->streetComplement);
    }

    public function testLeTotalAttenduEnChaineEstConvertiEnEntier(): void
    {
        $donnees = new CheckoutData();

        $donnees->expectedTotalInCents = '199900';

        self::assertSame(199900, $donnees->expectedTotalInCents);
    }

    public function testValeursParDefaut(): void
    {
        $donnees = new CheckoutData();

        self::assertSame('FR', $donnees->countryCode);
        self::assertSame(0, $donnees->expectedTotalInCents);
        self::assertNull($donnees->streetComplement);
    }

    public function testToShippingAddressRecopieLesChamps(): void
    {
        $donnees = new CheckoutData();
        $donnees->fullName = 'Léa Dubois';
        $donnees->street = '5 avenue du Conservatoire';
        $donnees->streetComplement = 'Bâtiment B';
        $donnees->postalCode = '75009';
        $donnees->city = 'Paris';
        $donnees->countryCode = 'fr';

        $adresse = $donnees->toShippingAddress();

        self::assertSame('Léa Dubois', $adresse->getFullName());
        self::assertSame('5 avenue du Conservatoire', $adresse->getStreet());
        self::assertSame('Bâtiment B', $adresse->getStreetComplement());
        self::assertSame('75009', $adresse->getPostalCode());
        self::assertSame('Paris', $adresse->getCity());
        self::assertSame('FR', $adresse->getCountryCode());
    }

    public function testPrefillRecopieUneAdresseLivrable(): void
    {
        $donnees = new CheckoutData();

        $donnees->prefill(new ShippingAddress('Marc Lefèvre', '8 place Saint-Lambert', null, '4000', 'Liège', 'BE'));

        self::assertSame('Marc Lefèvre', $donnees->fullName);
        self::assertSame('8 place Saint-Lambert', $donnees->street);
        self::assertNull($donnees->streetComplement);
        self::assertSame('4000', $donnees->postalCode);
        self::assertSame('Liège', $donnees->city);
        self::assertSame('BE', $donnees->countryCode);
    }

    public function testPrefillConserveLePaysParDefautSiLePaysNEstPasLivrable(): void
    {
        $donnees = new CheckoutData();

        $donnees->prefill(new ShippingAddress('Bob', '1 Main St', null, '10001', 'New York', 'US'));

        self::assertSame('FR', $donnees->countryCode, 'Un pays non livrable n\'est pas pré-rempli.');
    }
}
