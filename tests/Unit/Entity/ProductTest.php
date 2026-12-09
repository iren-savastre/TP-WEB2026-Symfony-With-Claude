<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use App\Enum\ProductCondition;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\UuidV7;

final class ProductTest extends TestCase
{
    public function testValeursParDefaut(): void
    {
        $product = new Product();

        self::assertInstanceOf(UuidV7::class, $product->getId());
        self::assertSame(0, $product->getStock());
        self::assertTrue($product->isActive());
        self::assertNull($product->getImageFilename());
    }

    public function testValeursParDefautDesChampsCollection(): void
    {
        $product = new Product();

        self::assertNull($product->getBrand());
        self::assertNull($product->getYearOfManufacture());
        self::assertSame(ProductCondition::New, $product->getCondition());
    }

    public function testSlugRecalculeDepuisLeNom(): void
    {
        $product = (new Product())->setName('Piano à queue Érard 1905');

        self::assertSame('piano-a-queue-erard-1905', $product->getSlug());
    }

    public function testSlugDUnNomRoumainADiacritiquesAVirgule(): void
    {
        // ț = U+021B, Ț = U+021A (virgule souscrite), â = U+00E2, ă = U+0103 : translittérés sans perte de lettre.
        $product = (new Product())->setName("Tr\u{00E2}mbi\u{021B}\u{0103} din \u{021A}ara Mo\u{021B}ilor");

        self::assertSame('trambita-din-tara-motilor', $product->getSlug());
    }

    public function testSetImageFileMetAJourUpdatedAt(): void
    {
        $product = new Product();
        $avant = $product->getUpdatedAt();
        usleep(2000);

        $product->setImageFile(new File(__FILE__));

        self::assertGreaterThan($avant, $product->getUpdatedAt());
    }

    public function testSetImageFileNullNeTouchePasUpdatedAt(): void
    {
        $product = new Product();
        $avant = $product->getUpdatedAt();
        usleep(2000);

        $product->setImageFile(null);

        self::assertSame($avant, $product->getUpdatedAt());
    }
}
