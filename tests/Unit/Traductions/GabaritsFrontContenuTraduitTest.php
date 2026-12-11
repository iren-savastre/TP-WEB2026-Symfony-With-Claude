<?php

declare(strict_types=1);

namespace App\Tests\Unit\Traductions;

use PHPUnit\Framework\TestCase;

/**
 * ADR 0013 § 5 et « Conséquences » : sur le front, plus aucun product.name, product.description ni category.name
 * (qui afficheraient le français sans erreur) ; on écrit nameIn(app.locale) / descriptionIn(app.locale).
 * Exclus : le back-office (français) et les e-mails (ils lisent le snapshot de la commande).
 */
final class GabaritsFrontContenuTraduitTest extends TestCase
{
    /** Une clé de traduction entre guillemets (« 'product.description'|trans ») n'est pas visée. */
    private const string MOTIF = '/(?<![\'"\w])(product|category)\.(name|description)\b/';

    /** Dossiers de templates/ hors front. */
    private const array EXCLUS = ['admin/', 'emails/', 'bundles/EasyAdminBundle/'];

    public function testAucunGabaritDuFrontNAfficheLeContenuFrancaisDirectement(): void
    {
        $racine = \dirname(__DIR__, 3).'/templates/';
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        $verifies = 0;

        foreach ($iterateur as $fichier) {
            \assert($fichier instanceof \SplFileInfo);
            $chemin = substr($fichier->getPathname(), \strlen($racine));
            if (!str_ends_with($chemin, '.twig') || array_any(self::EXCLUS, static fn (string $d): bool => str_starts_with($chemin, $d))) {
                continue;
            }
            ++$verifies;
            foreach (file($fichier->getPathname()) ?: [] as $numero => $ligne) {
                self::assertDoesNotMatchRegularExpression(self::MOTIF, $ligne, \sprintf('%s:%d affiche le contenu français : utiliser nameIn(app.locale) / descriptionIn(app.locale).', $chemin, $numero + 1));
            }
        }

        self::assertGreaterThan(10, $verifies, 'Les gabarits du front ont bien été parcourus.');
    }
}
