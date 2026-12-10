<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Dto\Checkout\CheckoutData;
use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Service\Order\CheckoutService;
use App\Service\Order\Exception\EmailNotVerifiedException;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Aucune commande pour un compte dont l'adresse e-mail n'est pas vérifiée (ADR 0012 §2). */
final class CheckoutServiceEmailNonVerifieTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        self::getContainer()->get(RequestStack::class)->push($requete);
    }

    private function donnees(int $total): CheckoutData
    {
        $donnees = new CheckoutData();
        $donnees->fullName = 'Nina Nouvelle';
        $donnees->street = '12 rue des Lilas';
        $donnees->postalCode = '69003';
        $donnees->city = 'Lyon';
        $donnees->countryCode = 'FR';
        $donnees->expectedTotalInCents = $total;

        return $donnees;
    }

    public function testUnCompteNonVerifieLeveEmailNotVerifiedExceptionSansRienEcrire(): void
    {
        $utilisateur = UserFactory::new()->unverified()->create(['email' => 'nouveau@example.com']);
        $produit = $this->creerProduit(['priceInCents' => 2000, 'stock' => 5]);
        $this->session->set('cart', [$produit->getId()->toRfc4122() => 2]);
        $em = self::getContainer()->get(EntityManagerInterface::class);

        try {
            self::getContainer()->get(CheckoutService::class)->placeOrder($utilisateur, $this->donnees(4000));
            self::fail('Un compte non vérifié ne doit pas pouvoir commander.');
        } catch (EmailNotVerifiedException) {
            // attendu
        }

        self::assertTrue($em->isOpen(), 'L\'EntityManager reste ouvert : l\'exception précède toute transaction.');
        self::assertSame(0, $em->getRepository(Order::class)->count([]), 'Aucune commande créée.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get('cart'), 'Le panier est intact.');
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        self::assertSame([], array_filter($transport->getSent(), static fn ($e): bool => $e->getMessage() instanceof SendEmailMessage), 'Aucun e-mail.');
    }

    public function testUnCompteVerifieCommandeNormalement(): void
    {
        $utilisateur = UserFactory::createOne(['email' => 'julien@example.com']);
        $produit = $this->creerProduit(['priceInCents' => 2000, 'stock' => 5]);
        $this->session->set('cart', [$produit->getId()->toRfc4122() => 2]);

        $commande = self::getContainer()->get(CheckoutService::class)->placeOrder($utilisateur, $this->donnees(4000));

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(4000, $commande->getTotalInCents());
    }
}
