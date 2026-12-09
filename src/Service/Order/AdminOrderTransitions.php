<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Enum\CancellationReason;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Service\Admin\AdminAuditLogger;
use App\Service\Order\Exception\OrderTransitionException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transitions déclenchées à la main par un administrateur. La transition « pay » est réservée
 * à la passerelle de paiement (OrderPaymentService) et « checkout » au client.
 * La commande est relue sous verrou : son statut en mémoire peut être périmé (paiement concurrent).
 */
class AdminOrderTransitions
{
    /** @var list<OrderTransition> */
    public const array ALLOWED = [OrderTransition::Ship, OrderTransition::Cancel, OrderTransition::Refund];

    public function __construct(
        private readonly OrderTransitions $transitions,
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminAuditLogger $audit,
    ) {
    }

    public function isAllowed(OrderTransition $transition): bool
    {
        return \in_array($transition, self::ALLOWED, true);
    }

    /** Vrai si la transition est réservée à l'administration ET possible depuis le statut actuel. */
    public function canApply(Order $order, OrderTransition $transition): bool
    {
        return $this->isAllowed($transition) && $this->transitions->can($order, $transition);
    }

    /**
     * @throws OrderTransitionException si la transition n'est pas autorisée ou refusée par le workflow
     */
    public function apply(Order $order, OrderTransition $transition): void
    {
        if (!$this->isAllowed($transition)) {
            throw new OrderTransitionException(\sprintf('La transition « %s » ne peut pas être déclenchée depuis le back-office.', $transition->value));
        }

        $statutAvant = null;

        // Pas d'exception dans la transaction : elle fermerait l'EntityManager.
        $refus = $this->entityManager->wrapInTransaction(function () use ($order, $transition, &$statutAvant): ?OrderTransitionException {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $statutAvant = $order->getStatus();

            try {
                // Annulation par la boutique : le client en est prévenu par e-mail (ADR 0011 §2).
                $this->transitions->apply($order, $transition, OrderTransition::Cancel === $transition ? [CancellationReason::CONTEXT_KEY => CancellationReason::Admin] : []);
            } catch (OrderTransitionException $e) {
                return $e;
            }
            $this->entityManager->flush();

            return null;
        });

        if (null !== $refus) {
            throw $refus;
        }

        $this->audit->info('transition', 'Order', $order->getId()->toRfc4122(), [
            'reference' => $order->getReference(),
            'transition' => $transition->value,
            'status_before' => $statutAvant?->value,
            'status_after' => $order->getStatus()->value,
        ]);
    }

    /** Libellé du statut obtenu après la transition (message flash). */
    public static function targetStatus(OrderTransition $transition): ?OrderStatus
    {
        return match ($transition) {
            OrderTransition::Ship => OrderStatus::Shipped,
            OrderTransition::Cancel => OrderStatus::Cancelled,
            OrderTransition::Refund => OrderStatus::Refunded,
            default => null,
        };
    }
}
