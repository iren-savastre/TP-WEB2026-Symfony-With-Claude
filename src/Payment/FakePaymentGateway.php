<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle par défaut (sandbox) : renvoie vers la page de simulation interne (FakePaymentController).
 *
 * Pour basculer vers Stripe Test Mode sans toucher aux contrôleurs : créer une classe
 * StripePaymentGateway implements PaymentGatewayInterface dont startPayment() crée une session
 * Checkout Stripe (clés de test) et renvoie son URL ; déplacer l'alias (#[AsAlias]) sur cette classe
 * (ou le redéfinir dans services.yaml) ; recevoir la confirmation par un webhook Stripe via le composant
 * Symfony Webhook (RequestParser + RemoteEvent consumer) qui appelle OrderPaymentService::confirm()
 * ou abandon(). Le contrôleur de simulation peut alors être retiré.
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function startPayment(Order $order): string
    {
        return $this->urlGenerator->generate('app_fake_payment', ['id' => $order->getId()->toRfc4122()]);
    }
}
