<?php

declare(strict_types=1);

namespace App\Tests\Integration\Payment;

use App\Entity\Order;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FakePaymentGatewayTest extends KernelTestCase
{
    public function testLInterfaceEstResolueEnPasserelleFactice(): void
    {
        self::bootKernel();

        self::assertInstanceOf(FakePaymentGateway::class, self::getContainer()->get(PaymentGatewayInterface::class));
    }

    public function testLeDemarrageDuPaiementRenvoieLaPageDeSimulation(): void
    {
        self::bootKernel();
        $commande = new Order();

        $url = self::getContainer()->get(PaymentGatewayInterface::class)->startPayment($commande);

        self::assertSame('/fr/paiement/simulation/'.$commande->getId()->toRfc4122(), $url);
    }
}
