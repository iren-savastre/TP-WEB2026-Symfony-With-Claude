<?php

declare(strict_types=1);

namespace App\Tests\Functional\Home;

use App\Enum\AppLocale;
use App\Enum\InstrumentFamily;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Sections « Découvrir le bucium » et « Découvrir la flûte de Pan » de l'accueil (étape 20) : titre et texte
 * traduits, lien vers la famille du catalogue dans la langue courante, photo (asset statique) avec un texte
 * alternatif et une mention de crédit visible (auteur, licence, page Commons).
 */
final class SectionsDecouvrirTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** Auteur et licence attendus sous chaque photo (src/DataFixtures/images/CREDITS.md, « Page d'accueil »). */
    private const array CREDITS = [
        'bucium' => ['auteur' => 'Nicolae Ionescu', 'licence' => 'https://creativecommons.org/licenses/by-sa/4.0/'],
        'pan_flute' => ['auteur' => 'Zserghei', 'licence' => null],
    ];

    /**
     * @return iterable<string, array{string, string}> [langue, famille]
     */
    public static function languesEtFamilles(): iterable
    {
        foreach (AppLocale::cases() as $langue) {
            foreach (InstrumentFamily::cases() as $famille) {
                yield $langue->value.' '.$famille->value => [$langue->value, $famille->value];
            }
        }
    }

    private function traduire(string $cle, string $langue): string
    {
        return self::getContainer()->get(TranslatorInterface::class)->trans($cle, [], 'messages', $langue);
    }

    #[DataProvider('languesEtFamilles')]
    public function testLaSectionDecouvrirEstTraduiteEtLieeAuCatalogueFiltre(string $langue, string $famille): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/'.$langue);

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('section#decouvrir-'.$famille);
        self::assertCount(1, $section, "Section « Découvrir » $famille présente en « $langue ».");

        $cle = 'home.discover.'.$famille;
        self::assertSame($this->traduire($cle.'.title', $langue), trim($section->filter('h2')->text()), 'Titre traduit.');
        self::assertSame($this->traduire($cle.'.text', $langue), trim($section->filter('.discover-text p')->first()->text()), 'Texte de présentation traduit.');
        self::assertSame('decouvrir-'.$famille.'-titre', $section->attr('aria-labelledby'), 'Section nommée par son titre.');

        $lien = $section->filter('.discover-text a');
        self::assertSame('/'.$langue.'/catalogue?famille='.$famille, $lien->attr('href'), 'Lien vers la famille du catalogue, dans la langue courante.');
        self::assertSame($this->traduire($cle.'.link', $langue), trim($lien->text()));
    }

    #[DataProvider('languesEtFamilles')]
    public function testLaPhotoADuTexteAlternatifEtUnCreditVisible(string $langue, string $famille): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/'.$langue);

        $figure = $crawler->filter('section#decouvrir-'.$famille.' figure');
        self::assertCount(1, $figure);

        $image = $figure->filter('img');
        $alt = (string) $image->attr('alt');
        self::assertNotSame('', trim($alt), 'Texte alternatif non vide.');
        self::assertSame($this->traduire('home.discover.'.$famille.'.photo_alt', $langue), $alt, 'Texte alternatif traduit.');
        self::assertMatchesRegularExpression('#^/assets/images/decouvrir/[a-z0-9-]+-[A-Za-z0-9_-]{7}\.jpg$#', (string) $image->attr('src'), 'Photo servie par AssetMapper.');

        $credit = $figure->filter('figcaption');
        self::assertCount(1, $credit, 'Mention de crédit sous la photo.');
        self::assertStringContainsString(self::CREDITS[$famille]['auteur'], $credit->text(), 'Auteur cité.');
        self::assertCount(1, $credit->filter('a[href^="https://commons.wikimedia.org/wiki/File:"]'), 'Lien vers la page Commons.');

        $licence = self::CREDITS[$famille]['licence'];
        if (null !== $licence) {
            self::assertSame($licence, $credit->filter('a[rel="license"]')->attr('href'), 'Lien vers la licence (attribution CC BY-SA).');
        } else {
            self::assertStringContainsString($this->traduire('home.discover.credit.public_domain', $langue), $credit->text(), 'Domaine public indiqué.');
        }
    }

    public function testLeContexteFunebreDeLaPhotoSourceNApparaitPasSurLaPage(): void
    {
        $client = static::createClient();

        foreach (AppLocale::cases() as $langue) {
            $html = (string) $client->request('GET', '/'.$langue->value)->filter('main')->html();
            foreach (['Înmormântare', 'înmormânt', 'funéra', 'funera', 'Liuzii'] as $motInterdit) {
                self::assertStringNotContainsStringIgnoringCase(
                    $motInterdit,
                    $this->sansLiensCommons($html),
                    "« $motInterdit » absent du texte de la page « {$langue->value} » (le lien Commons mis à part).",
                );
            }
        }
    }

    public function testLesPhotosDeLAccueilExistentEnAssetsStatiques(): void
    {
        $racine = \dirname(__DIR__, 3);
        $client = static::createClient();
        $crawler = $client->request('GET', '/fr');

        $sources = $crawler->filter('.discover-figure img')->each(static fn ($img): string => (string) $img->attr('src'));
        self::assertCount(\count(InstrumentFamily::cases()), $sources);
        foreach ($sources as $src) {
            // AssetMapper ajoute une empreinte au nom : « nom-AbC1234.jpg » → assets/images/decouvrir/nom.jpg.
            $fichier = preg_replace('#^/assets/(.+)-[A-Za-z0-9_-]{7}\.jpg$#', '$1.jpg', $src);
            self::assertFileExists($racine.'/assets/'.$fichier, 'Asset présent pour '.$src);
        }
    }

    /** Retire les URL Commons (dont le nom de fichier d'origine) avant de chercher un mot dans la page. */
    private function sansLiensCommons(string $html): string
    {
        return (string) preg_replace('#https://commons\.wikimedia\.org/wiki/File:[^"]+#', '', $html);
    }
}
