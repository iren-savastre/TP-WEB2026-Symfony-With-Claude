<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Garde-fou : un jeton CSRF stateless rendu par un gabarit doit être dans un input que le script
 * assets/controllers/csrf_protection_controller.js sait repérer, sinon il n'y a pas de double-submit.
 */
final class JetonsCsrfStatelessGabaritsTest extends TestCase
{
    public function testChaqueJetonStatelessEstRenduDansUnInputReconnuParLeScript(): void
    {
        $racine = \dirname(__DIR__, 3);
        $config = Yaml::parseFile($racine.'/config/packages/csrf.yaml');
        $ids = $config['framework']['csrf_protection']['stateless_token_ids'] ?? [];
        self::assertNotEmpty($ids, 'stateless_token_ids introuvable dans csrf.yaml.');

        $trouves = 0;
        foreach (Finder::create()->files()->in($racine.'/templates')->name('*.twig') as $fichier) {
            $contenu = $fichier->getContents();
            if (!preg_match_all('/csrf_token\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $contenu, $m, \PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m[1] as [$id, $position]) {
                if (!\in_array($id, $ids, true)) {
                    continue;
                }
                ++$trouves;
                $debut = strrpos(substr($contenu, 0, $position), '<');
                $fin = strpos($contenu, '>', $position);
                $balise = substr($contenu, false === $debut ? 0 : $debut, (false === $fin ? \strlen($contenu) : $fin) - (false === $debut ? 0 : $debut) + 1);

                self::assertTrue(
                    str_starts_with($balise, '<input')
                    && (str_contains($balise, 'data-controller="csrf-protection"') || str_contains($balise, 'name="_csrf_token"')),
                    \sprintf('%s : csrf_token(\'%s\') doit être dans un input data-controller="csrf-protection" ou name="_csrf_token". Balise : %s', $fichier->getRelativePathname(), $id, $balise),
                );
            }
        }
        self::assertGreaterThan(0, $trouves, 'Aucun csrf_token stateless trouvé dans templates/ : le garde-fou ne vérifie rien.');
    }
}
