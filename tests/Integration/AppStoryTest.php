<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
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
        self::assertGreaterThanOrEqual(30, $em->getRepository(Product::class)->count([]), 'Le catalogue doit contenir au moins 30 produits.');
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

    public function testChaqueProduitADeSaPropreImageVersionneeSaufExceptionsDocumentees(): void
    {
        AppStory::load();

        // Aucune photo libre trouvée pour ces produits (voir src/DataFixtures/images/CREDITS.md).
        $sansPhoto = ['Housse de protection pour piano à queue'];
        $sources = \dirname(__DIR__, 2).'/src/DataFixtures/images/';
        $images = [];

        foreach ($this->em()->getRepository(Product::class)->findAll() as $product) {
            $image = $product->getImageFilename();
            if (\in_array($product->getName(), $sansPhoto, true)) {
                self::assertNull($image, 'Produit listé sans photo : '.$product->getName());
                continue;
            }
            self::assertNotNull($image, 'Image manquante pour '.$product->getName());
            self::assertFileExists($sources.$image, 'Image source non versionnée pour '.$product->getName());
            self::assertArrayNotHasKey($image, $images, 'Image partagée par « '.$product->getName().' » et « '.($images[$image] ?? '').' ».');
            $images[$image] = $product->getName();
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
}
