<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Non-régression F2/F3 : bornes de dimensions d'image, de stock et de position. */
final class LimitesValidationTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function image(int $largeur, int $hauteur): File
    {
        if (!\extension_loaded('gd')) {
            self::markTestSkipped('Extension GD indisponible.');
        }
        $chemin = tempnam(sys_get_temp_dir(), 'img').'.png';
        $this->fichiers[] = $chemin;
        $img = imagecreatetruecolor($largeur, $hauteur);
        imagepng($img, $chemin);

        return new File($chemin);
    }

    /** @return list<string> */
    private function violationsImage(File $fichier): array
    {
        $produit = (new Product())->setImageFile($fichier);
        $messages = [];
        foreach ($this->validator()->validateProperty($produit, 'imageFile') as $v) {
            $messages[] = (string) $v->getMessage();
        }

        return $messages;
    }

    public function testImageDeTailleNormaleAcceptee(): void
    {
        self::assertSame([], $this->violationsImage($this->image(800, 600)));
    }

    public function testImageDe4000PixelsAcceptee(): void
    {
        self::assertSame([], $this->violationsImage($this->image(4000, 10)));
    }

    public function testImageTropLargeRefusee(): void
    {
        self::assertNotSame([], $this->violationsImage($this->image(4001, 10)), 'Largeur 4001 px refusée.');
    }

    public function testImageTropHauteRefusee(): void
    {
        self::assertNotSame([], $this->violationsImage($this->image(10, 4001)), 'Hauteur 4001 px refusée.');
    }

    public function testStockALaLimiteAccepte(): void
    {
        $produit = (new Product())->setStock(Product::STOCK_MAX);

        self::assertCount(0, $this->validator()->validateProperty($produit, 'stock'));
    }

    public function testStockAuDessusDeLaLimiteRefuse(): void
    {
        $produit = (new Product())->setStock(Product::STOCK_MAX + 1);

        self::assertCount(1, $this->validator()->validateProperty($produit, 'stock'));
    }

    public function testStockMaxVautUnMillion(): void
    {
        self::assertSame(1_000_000, Product::STOCK_MAX);
    }

    public function testPositionALaLimiteAcceptee(): void
    {
        $categorie = (new Category())->setPosition(65535);

        self::assertCount(0, $this->validator()->validateProperty($categorie, 'position'));
    }

    public function testPositionAuDessusDeLaLimiteRefusee(): void
    {
        $categorie = (new Category())->setPosition(65536);

        self::assertCount(1, $this->validator()->validateProperty($categorie, 'position'));
    }
}
