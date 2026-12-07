<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Workflow\OrderGuardSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderGuardSubscriberTest extends TestCase
{
    private OrderGuardSubscriber $garde;

    protected function setUp(): void
    {
        $this->garde = new OrderGuardSubscriber();
    }

    private function produit(int $stock = 5, bool $actif = true): Product
    {
        return (new Product())->setName('Clarinette')->setPriceInCents(1000)->setStock($stock)->setActive($actif);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('A B', '1 rue X', null, '75001', 'Paris', 'FR');
    }

    private function commandeComplete(): Order
    {
        $commande = (new Order())
            ->setUser((new User())->setEmail('a@example.com'))
            ->setCustomerEmail('a@example.com')
            ->setShippingAddress($this->adresse());
        $commande->addItem($this->produit(), 1);

        return $commande;
    }

    /**
     * @return list<string> codes des blocages
     */
    private function codes(string $methode, Order $commande): array
    {
        $evenement = new GuardEvent($commande, new Marking(['cart' => 1]), new Transition('t', 'cart', 'pending_payment'));
        $this->garde->$methode($evenement);

        $codes = [];
        foreach ($evenement->getTransitionBlockerList() as $blocage) {
            $codes[] = $blocage->getCode();
        }

        return $codes;
    }

    public function testCheckoutAutoriseUneCommandeComplete(): void
    {
        self::assertSame([], $this->codes('guardCheckout', $this->commandeComplete()));
    }

    public function testCheckoutBloqueUneCommandeSansLigne(): void
    {
        $commande = (new Order())
            ->setUser((new User())->setEmail('a@example.com'))
            ->setCustomerEmail('a@example.com')
            ->setShippingAddress($this->adresse());

        self::assertSame(['order_empty'], $this->codes('guardCheckout', $commande));
    }

    public function testCheckoutBloqueUneCommandeSansClient(): void
    {
        $commande = $this->commandeComplete()->setUser(null);

        self::assertSame(['order_no_customer'], $this->codes('guardCheckout', $commande));
    }

    public function testCheckoutBloqueUneCommandeAvecEmailBlanc(): void
    {
        $commande = $this->commandeComplete()->setCustomerEmail('   ');

        self::assertSame(['order_no_email'], $this->codes('guardCheckout', $commande));
    }

    public function testCheckoutBloqueUneCommandeSansAdresse(): void
    {
        $commande = (new Order())->setUser((new User())->setEmail('a@example.com'))->setCustomerEmail('a@example.com');
        $commande->addItem($this->produit(), 1);

        self::assertSame(['order_no_address'], $this->codes('guardCheckout', $commande));
    }

    public function testCheckoutCumuleToutesLesRaisonsDeBlocage(): void
    {
        self::assertEqualsCanonicalizing(
            ['order_empty', 'order_no_customer', 'order_no_email', 'order_no_address'],
            $this->codes('guardCheckout', new Order()),
        );
    }

    public function testPayAutoriseUnStockSuffisant(): void
    {
        self::assertSame([], $this->codes('guardPay', $this->commandeComplete()));
    }

    public function testPayAutoriseUnStockExactementEgalALaQuantite(): void
    {
        $commande = new Order();
        $commande->addItem($this->produit(stock: 3), 3);

        self::assertSame([], $this->codes('guardPay', $commande));
    }

    public function testPayBloqueUnProduitInactif(): void
    {
        $produit = $this->produit();
        $commande = new Order();
        $commande->addItem($produit, 1);
        $produit->setActive(false);

        self::assertSame(['product_unavailable'], $this->codes('guardPay', $commande));
    }

    public function testPayBloqueUnStockInferieurALaQuantite(): void
    {
        $produit = $this->produit(stock: 5);
        $commande = new Order();
        $commande->addItem($produit, 4);
        $produit->setStock(3);

        self::assertSame(['product_out_of_stock'], $this->codes('guardPay', $commande));
    }

    public function testPayBloqueUnProduitSupprime(): void
    {
        $commande = new Order();
        $ligne = (new \ReflectionClass(OrderItem::class))->newInstanceWithoutConstructor();
        // Ligne dont le produit a été supprimé (ON DELETE SET NULL) : le constructeur privé initialise les propriétés readonly.
        (new \ReflectionMethod(OrderItem::class, '__construct'))->invoke($ligne, $commande, null, 'Piano disparu', null, 100, 1);
        $commande->getItems()->add($ligne);

        self::assertSame(['product_unavailable'], $this->codes('guardPay', $commande));
    }

    public function testLesGardesIgnorentUnSujetQuiNEstPasUneCommande(): void
    {
        $evenement = new GuardEvent(new \stdClass(), new Marking(['cart' => 1]), new Transition('t', 'cart', 'paid'));

        $this->garde->guardCheckout($evenement);
        $this->garde->guardPay($evenement);

        self::assertFalse($evenement->isBlocked());
    }
}
