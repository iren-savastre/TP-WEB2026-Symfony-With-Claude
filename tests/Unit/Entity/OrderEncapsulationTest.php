<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Garde-fous de l'ADR 0004 : le statut n'est écrit que par OrderStatusMarkingStore.
 */
final class OrderEncapsulationTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function methodesInterdites(): iterable
    {
        yield 'setStatus' => ['setStatus'];
        yield 'setPaidAt' => ['setPaidAt'];
        yield 'setShippedAt' => ['setShippedAt'];
    }

    #[DataProvider('methodesInterdites')]
    public function testOrderNExposeAucunMutateurPublicDEtape(string $methode): void
    {
        $publique = method_exists(Order::class, $methode) && (new \ReflectionMethod(Order::class, $methode))->isPublic();

        self::assertFalse($publique, \sprintf('Order::%s() ne doit pas être publique.', $methode));
    }

    public function testChangeStatusEstPrivee(): void
    {
        self::assertTrue((new \ReflectionMethod(Order::class, 'changeStatus'))->isPrivate());
    }

    public function testLaProprieteStatusNEstPasPublique(): void
    {
        self::assertFalse((new \ReflectionProperty(Order::class, 'status'))->isPublic());
    }

    public function testAucunFichierDeSrcNeContourneLeWorkflow(): void
    {
        $racine = \dirname(__DIR__, 3).'/src';
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));

        $fautifs = [];
        foreach ($iterateur as $fichier) {
            if ('php' !== $fichier->getExtension()) {
                continue;
            }
            $source = (string) file_get_contents($fichier->getPathname());
            if (str_contains($source, '->setStatus(')) {
                $fautifs[] = $fichier->getPathname().' (->setStatus())';
            }
            if (1 === preg_match('/ReflectionProperty\(\s*Order::class\s*,\s*[\'"]status[\'"]/', $source)) {
                $fautifs[] = $fichier->getPathname().' (ReflectionProperty sur Order::status)';
            }
        }

        self::assertSame([], $fautifs, 'Le statut ne doit être écrit que par le workflow (ADR 0004).');
    }
}
