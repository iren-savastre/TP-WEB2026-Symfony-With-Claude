<?php

declare(strict_types=1);

namespace App\Tests\Unit\Traductions;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Aucun HTML dans les catalogues du projet (audit étape 14, B2) : les gabarits n'ont ainsi jamais besoin de |raw
 * sur une traduction, et un paramètre ICU ajouté plus tard ne peut pas injecter de balise.
 */
final class CataloguesSansHtmlTest extends TestCase
{
    private const DOSSIER = __DIR__.'/../../../translations/';

    /**
     * @return iterable<string, array{string}>
     */
    public static function fichiers(): iterable
    {
        $fichiers = glob(self::DOSSIER.'*.yaml');
        self::assertNotFalse($fichiers);
        self::assertNotSame([], $fichiers, 'Aucun catalogue trouvé.');
        foreach ($fichiers as $fichier) {
            yield basename($fichier) => [$fichier];
        }
    }

    #[DataProvider('fichiers')]
    public function testAucuneBaliseHtmlDansLesTraductions(string $fichier): void
    {
        $catalogue = Yaml::parseFile($fichier);
        self::assertIsArray($catalogue);

        foreach ($this->aplatir($catalogue) as $cle => $texte) {
            self::assertDoesNotMatchRegularExpression('~<\s*/?\s*[a-z]~i', $texte, \sprintf('Balise HTML dans « %s » (%s) : la mise en forme se fait dans le gabarit.', $cle, basename($fichier)));
        }
    }

    public function testLaDetectionRepereUneBalise(): void
    {
        self::assertMatchesRegularExpression('~<\s*/?\s*[a-z]~i', 'Commande <strong>{reference}</strong>');
        self::assertDoesNotMatchRegularExpression('~<\s*/?\s*[a-z]~i', '{count, plural, one {# article} other {# articles}} < 3');
    }

    /**
     * @param array<mixed> $noeud
     *
     * @return array<string, string>
     */
    private function aplatir(array $noeud, string $prefixe = ''): array
    {
        $resultat = [];
        foreach ($noeud as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                $resultat += $this->aplatir($valeur, $chemin);
            } elseif (\is_string($valeur)) {
                $resultat[$chemin] = $valeur;
            }
        }

        return $resultat;
    }
}
