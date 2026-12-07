<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Gardes métier du workflow « order_process » (aucune garde de sécurité : voir ADR 0005).
 */
final class OrderGuardSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.guard.checkout' => 'guardCheckout',
            'workflow.order_process.guard.pay' => 'guardPay',
        ];
    }

    /** Une commande ne peut être validée que complète : lignes, client, e-mail et adresse de livraison. */
    public function guardCheckout(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        if ($order->getItems()->isEmpty()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', 'order_empty'));
        }
        if (null === $order->getUser()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande doit être rattachée à un client.', 'order_no_customer'));
        }
        if ('' === trim($order->getCustomerEmail())) {
            $event->addTransitionBlocker(new TransitionBlocker("L'adresse e-mail du client est obligatoire.", 'order_no_email'));
        }
        if (null === $order->getShippingAddress()) {
            $event->addTransitionBlocker(new TransitionBlocker('Une adresse de livraison est obligatoire.', 'order_no_address'));
        }
    }

    /**
     * Paiement impossible si un produit a disparu, est désactivé ou n'est plus en quantité suffisante
     * (le verrou des produits est posé par l'appelant, étape 10 — ADR 0006).
     */
    public function guardPay(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product || !$product->isActive()) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('« %s » n\'est plus disponible.', $item->getProductName()), 'product_unavailable'));
            } elseif ($product->getStock() < $item->getQuantity()) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('« %s » n\'est plus disponible en quantité suffisante.', $item->getProductName()), 'product_out_of_stock'));
            }
        }
    }
}
