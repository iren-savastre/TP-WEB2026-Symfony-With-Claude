<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\CancellationReason;
use App\Enum\OrderEmail;
use App\Service\Order\OrderMailer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * E-mails de suivi de commande (ADR 0011) : expédiée, remboursée, annulée. Reçus après la transition, dans la
 * transaction de l'appelant : l'e-mail mis en file Messenger est annulé avec elle (ADR 0011 §4).
 * La confirmation de paiement reste dans OrderPaidSubscriber (elle porte aussi le décrément du stock).
 */
final class OrderStatusEmailSubscriber
{
    public function __construct(
        private readonly OrderMailer $orderMailer,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.ship')]
    public function onShipped(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->orderMailer->send($order, OrderEmail::Shipped);
        }
    }

    #[AsEventListener(event: 'workflow.order_process.completed.refund')]
    public function onRefunded(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->orderMailer->send($order, OrderEmail::Refunded);
        }
    }

    /**
     * Liste blanche (ADR 0011 §2) : e-mail pour une rupture de stock ou une annulation par la boutique
     * seulement ; aucun pour un abandon, une commande remplacée ou une annulation sans raison.
     */
    #[AsEventListener(event: 'workflow.order_process.completed.cancel')]
    public function onCancelled(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        $reason = $event->getContext()[CancellationReason::CONTEXT_KEY] ?? null;
        if (!$order instanceof Order || !$reason instanceof CancellationReason || !$reason->notifiesCustomer()) {
            return;
        }

        // La valeur (chaîne) plutôt que l'enum : le contexte du gabarit est sérialisé vers le worker.
        $this->orderMailer->send($order, OrderEmail::Cancelled, ['reason' => $reason->value]);
    }
}
