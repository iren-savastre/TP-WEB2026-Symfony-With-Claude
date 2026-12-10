<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\InstrumentFamily;
use App\Enum\OrderStatus;
use App\Enum\ProductCondition;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLaStoryDeDemoSeChargeAvecLesVolumesAttendus(): void
    {
        AppStory::load();

        $em = $this->em();
        self::assertGreaterThanOrEqual(20, $em->getRepository(Product::class)->count([]), 'Le catalogue doit contenir au moins 20 produits.');
        self::assertGreaterThanOrEqual(5, $em->getRepository(User::class)->count([]), 'Il doit y avoir au moins 5 utilisateurs.');
        self::assertNotNull($em->getRepository(User::class)->findOneBy(['email' => 'admin@example.com']), 'Le compte admin de démo doit exister.');
        self::assertContains('ROLE_ADMIN', $em->getRepository(User::class)->findOneBy(['email' => 'admin@example.com'])->getRoles());
    }

    public function testLesProduitsOntDesPrixEnCentimesEntiersStrictementPositifs(): void
    {
        AppStory::load();

        foreach ($this->em()->getRepository(Product::class)->findAll() as $product) {
            self::assertGreaterThan(0, $product->getPriceInCents(), 'Prix invalide pour '.$product->getName());
        }
    }

    public function testChaqueProduitADeSaPropreImageVersionnee(): void
    {
        AppStory::load();

        $sources = \dirname(__DIR__, 2).'/src/DataFixtures/images/';
        $images = [];

        foreach ($this->em()->getRepository(Product::class)->findAll() as $product) {
            $image = $product->getImageFilename();
            self::assertNotNull($image, 'Image manquante pour '.$product->getName());
            self::assertFileExists($sources.$image, 'Image source non versionnée pour '.$product->getName());
            self::assertArrayNotHasKey($image, $images, 'Image partagée par « '.$product->getName().' » et « '.($images[$image] ?? '').' ».');
            $images[$image] = $product->getName();
        }
    }

    /** Étape 20 (amendement de l'ADR 0009) : 22 → 27 produits, chacun avec sa photo versionnée. */
    public function testLeCatalogueDeDemoCompte27ProduitsDontLesCinqAjoutsDeLEtape20(): void
    {
        AppStory::load();

        $produits = $this->em()->getRepository(Product::class);
        self::assertSame(27, $produits->count([]), 'Le catalogue de démo compte 27 produits.');
        self::assertSame(27, \count(glob(\dirname(__DIR__, 2).'/src/DataFixtures/images/*.jpg') ?: []), 'Une photo versionnée par produit, ni plus ni moins.');

        $ajouts = [
            'Flûte de Pan des îles Salomon (collection)' => ['flute-de-pan-salomon.jpg', InstrumentFamily::PanFlute],
            'Nai alto courbé 22 tubes, cadre acajou' => ['nai-alto-courbe-22.jpg', InstrumentFamily::PanFlute],
            'Bucium courbe décoré au fer' => ['bucium-courbe-decore.jpg', InstrumentFamily::Bucium],
            'Kougikly russes 8 tubes en roseau' => ['kougikly-russes-8.jpg', InstrumentFamily::PanFlute],
            'Flûte de Pan d\'Ica à coquillages (collection)' => ['flute-de-pan-ica-coquillages.jpg', InstrumentFamily::PanFlute],
        ];
        foreach ($ajouts as $nom => [$image, $famille]) {
            $produit = $produits->findOneBy(['name' => $nom]);
            self::assertNotNull($produit, "Produit « $nom » présent.");
            self::assertSame($image, $produit->getImageFilename(), "Photo de « $nom ».");
            self::assertSame($famille, $produit->getFamily(), "Famille de « $nom ».");
            self::assertGreaterThan(0, $produit->getStock(), "Stock de « $nom ».");
        }
    }

    public function testChaqueFamilleADesProduitsEtChaqueCategorieEstNonVide(): void
    {
        AppStory::load();

        $produits = $this->em()->getRepository(Product::class);
        foreach (InstrumentFamily::cases() as $famille) {
            self::assertGreaterThanOrEqual(8, $produits->count(['family' => $famille]), 'Au moins 8 produits pour '.$famille->value);
        }

        $categories = $this->em()->getRepository(Category::class)->findAll();
        self::assertNotEmpty($categories);
        foreach ($categories as $categorie) {
            self::assertGreaterThan(0, $produits->count(['category' => $categorie]), 'Catégorie vide : '.$categorie->getName());
        }
    }

    public function testLaCategorieAccessoiresContientLesDeuxFamilles(): void
    {
        AppStory::load();

        $categorie = $this->em()->getRepository(Category::class)->findOneBy(['name' => 'Accessoires et entretien']);
        self::assertNotNull($categorie, 'La catégorie « Accessoires et entretien » doit exister.');

        $familles = [];
        foreach ($this->em()->getRepository(Product::class)->findBy(['category' => $categorie]) as $produit) {
            $familles[$produit->getFamily()?->value] = true;
        }
        foreach (InstrumentFamily::cases() as $famille) {
            self::assertArrayHasKey($famille->value, $familles, 'Accessoires sans produit de la famille '.$famille->value);
        }
    }

    public function testAuMoinsTroisProduitsRestauresEtChaqueProduitALaMarque(): void
    {
        AppStory::load();

        $produits = $this->em()->getRepository(Product::class);
        self::assertGreaterThanOrEqual(3, $produits->count(['condition' => ProductCondition::Restored]), 'Au moins 3 produits restaurés.');
        foreach ($produits->findAll() as $produit) {
            self::assertNotSame('', trim((string) $produit->getBrand()), 'Marque vide pour '.$produit->getName());
        }
    }

    public function testLesTotauxDeCommandeSontEgauxALaSommeDesLignes(): void
    {
        AppStory::load();

        $orders = $this->em()->getRepository(Order::class)->findAll();
        self::assertNotEmpty($orders);

        $statuts = [];
        foreach ($orders as $order) {
            $statuts[] = $order->getStatus();
            $somme = 0;
            foreach ($order->getItems() as $item) {
                self::assertSame($item->getUnitPriceInCents() * $item->getQuantity(), $item->getLineTotalInCents());
                $somme += $item->getLineTotalInCents();
            }
            self::assertSame($somme, $order->getTotalInCents(), 'Total incohérent pour '.$order->getReference());
        }

        self::assertNotContains(OrderStatus::Cart, $statuts, 'Aucune commande « cart » n\'est persistée (le panier vit en session).');
        self::assertContains(OrderStatus::PendingPayment, $statuts);
        self::assertContains(OrderStatus::Paid, $statuts);
        self::assertContains(OrderStatus::Shipped, $statuts);
        self::assertContains(OrderStatus::Cancelled, $statuts);
    }

    public function testLesPaniersSontSansAdresseEtLesCommandesPayeesOntUneAdresse(): void
    {
        AppStory::load();

        foreach ($this->em()->getRepository(Order::class)->findAll() as $order) {
            if (OrderStatus::Cart === $order->getStatus()) {
                self::assertNull($order->getShippingAddress(), 'Un panier ne doit pas avoir d\'adresse.');
            } else {
                self::assertNotNull($order->getShippingAddress(), 'Commande sans adresse : '.$order->getReference());
            }
            if (OrderStatus::Shipped === $order->getStatus()) {
                self::assertNotNull($order->getPaidAt());
                self::assertNotNull($order->getShippedAt());
            }
        }
    }

    public function testUneCommandePayeeEnRoumainEstLivreeEnRoumanie(): void
    {
        AppStory::load();

        $commandes = array_values(array_filter(
            $this->em()->getRepository(Order::class)->findAll(),
            static fn (Order $commande): bool => AppLocale::Ro === $commande->getLocale(),
        ));
        self::assertNotEmpty($commandes, 'Au moins une commande de démo est en roumain.');
        foreach ($commandes as $commande) {
            self::assertSame('RO', $commande->getShippingAddress()?->getCountryCode(), 'Commande en roumain : livraison en Roumanie.');
        }
        self::assertContains(OrderStatus::Paid, array_map(static fn (Order $c): OrderStatus => $c->getStatus(), $commandes), 'La commande en roumain est payée.');
        self::assertNotNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'ioana.popescu@example.com']));
    }

    public function testLesAdressesBelgesDeDemoPortentLeCodePaysBE(): void
    {
        AppStory::load();

        $belges = array_filter(
            $this->em()->getRepository(Order::class)->findAll(),
            static fn (Order $commande): bool => \in_array($commande->getShippingAddress()?->getCity(), ['Liège', 'Anvers'], true),
        );
        self::assertNotEmpty($belges);
        foreach ($belges as $commande) {
            self::assertSame('BE', $commande->getShippingAddress()->getCountryCode(), 'Adresse belge : '.$commande->getReference());
        }
    }

    /** ADR 0012 : seul le compte « nouveau » est non vérifié, il montre le parcours de confirmation de l'adresse. */
    public function testSeulNouveauExampleComEstNonVerifieEtLesAutresComptesDeDemoLeSont(): void
    {
        AppStory::load();

        $utilisateurs = $this->em()->getRepository(User::class)->findAll();
        $nonVerifies = [];
        foreach ($utilisateurs as $utilisateur) {
            if (!$utilisateur->isEmailVerified()) {
                $nonVerifies[] = $utilisateur->getEmail();
            }
        }

        self::assertSame(['nouveau@example.com'], $nonVerifies, 'Seul nouveau@example.com est non vérifié.');
        foreach (['admin@example.com', 'client@example.com'] as $email) {
            self::assertTrue($this->em()->getRepository(User::class)->findOneBy(['email' => $email])->isEmailVerified(), $email.' doit être vérifié.');
        }
    }
}
