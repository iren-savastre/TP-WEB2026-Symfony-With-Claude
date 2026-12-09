<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\PanierSessionTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * F4 (audit étape 12) : LiipImagine ne lit que public/uploads/products ; les gabarits passent le nom de
 * fichier seul, jamais un chemin « uploads/products/... ».
 */
final class ImagesLiipImagineTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use PanierSessionTrait;
    use ResetDatabase;

    private const IMAGE = 'clarinette-la-buffet-r13.jpg';

    /** Vrai si le test a copié l'image source (public/uploads/ est ignoré par git, donc absent en CI). */
    private bool $imageCopiee = false;

    protected function tearDown(): void
    {
        if ($this->imageCopiee) {
            unlink(\dirname(__DIR__, 3).'/public/uploads/products/'.self::IMAGE);
            $this->imageCopiee = false;
        }
        // Supprime la miniature générée par le test (public/media/ est ignoré par git).
        foreach (['product_thumb', 'product_detail'] as $filtre) {
            $fichier = \dirname(__DIR__, 3).'/public/media/cache/'.$filtre.'/'.self::IMAGE;
            if (is_file($fichier)) {
                unlink($fichier);
            }
        }
        parent::tearDown();
    }

    public function testUneImageTeleverseeEstResolue(): void
    {
        $client = static::createClient();
        $racine = \dirname(__DIR__, 3);
        $cible = $racine.'/public/uploads/products/'.self::IMAGE;
        if (!is_file($cible)) {
            // Copie depuis les sources versionnées des fixtures (cas d'un clone neuf, comme en CI).
            self::assertTrue(copy($racine.'/src/DataFixtures/images/'.self::IMAGE, $cible), 'Copie de l\'image de démonstration.');
            $this->imageCopiee = true;
        }

        $client->request('GET', '/media/cache/resolve/product_thumb/'.self::IMAGE);

        self::assertTrue($client->getResponse()->isRedirect() || $client->getResponse()->isSuccessful(), 'Image existante : redirection vers le cache ou 200.');
    }

    /** @return iterable<string, array{string}> */
    public static function cheminsRefuses(): iterable
    {
        yield 'hors du dossier des produits (bundles)' => ['bundles/easyadmin/app.css'];
        yield 'dossier voisin de public' => ['../../assets/app.js'];
        yield 'traversée vers .env' => ['../../../.env'];
        yield 'traversée encodée' => ['..%2F..%2F..%2F.env'];
        yield 'image inexistante' => ['inexistante.jpg'];
    }

    #[DataProvider('cheminsRefuses')]
    public function testLesCheminsHorsDuDossierDesProduitsRenvoient404(string $chemin): void
    {
        $client = static::createClient();

        $client->request('GET', '/media/cache/resolve/product_thumb/'.$chemin);

        self::assertResponseStatusCodeSame(404, "Le chemin « $chemin » ne doit pas être résolu.");
    }

    private function produitAvecImage(): Product
    {
        return $this->creerProduit(['name' => 'Clarinette en la', 'imageFilename' => self::IMAGE]);
    }

    private function assertUrlsSansCheminUploads(string $html, string $contexte): void
    {
        self::assertMatchesRegularExpression('#/media/cache/resolve/product_(thumb|detail)/'.preg_quote(self::IMAGE, '#').'#', $html, "$contexte : URL LiipImagine avec le nom de fichier seul.");
        self::assertStringNotContainsString('resolve/product_thumb/uploads', $html, $contexte);
        self::assertStringNotContainsString('resolve/product_detail/uploads', $html, $contexte);
        self::assertStringNotContainsString('uploads%2Fproducts', $html, $contexte);
        self::assertDoesNotMatchRegularExpression('#media/cache/[^"\']*uploads/products#', $html, "$contexte : pas de « uploads/products » dans l'URL de cache.");
    }

    public function testLeCatalogueGenereDesUrlsSansCheminUploads(): void
    {
        $client = static::createClient();
        $this->produitAvecImage();

        $client->request('GET', '/fr/catalogue');

        self::assertResponseIsSuccessful();
        $this->assertUrlsSansCheminUploads((string) $client->getResponse()->getContent(), 'Catalogue');
    }

    public function testLaFicheProduitGenereDesUrlsSansCheminUploads(): void
    {
        $client = static::createClient();
        $produit = $this->produitAvecImage();

        $client->request('GET', '/fr/catalogue/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $this->assertUrlsSansCheminUploads((string) $client->getResponse()->getContent(), 'Fiche produit');
    }

    public function testLePanierGenereDesUrlsSansCheminUploads(): void
    {
        $client = static::createClient();
        $produit = $this->produitAvecImage();
        $this->remplirPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        $this->assertUrlsSansCheminUploads((string) $client->getResponse()->getContent(), 'Panier');
    }

    public function testLeRecapitulatifDeCommandeGenereDesUrlsSansCheminUploads(): void
    {
        $client = static::createClient();
        $produit = $this->produitAvecImage();
        $user = UserFactory::createOne();
        $commande = OrderFactory::createOne([
            'user' => $user,
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$produit, 1]],
        ]);
        $client->loginUser($user);

        $client->request('GET', '/fr/mon-compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $this->assertUrlsSansCheminUploads((string) $client->getResponse()->getContent(), 'Récapitulatif de commande');
    }
}
