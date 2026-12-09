<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Enum\CancellationReason;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Enum\PaymentResult;
use App\Repository\ProductRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Issue d'un paiement, indépendante de la passerelle utilisée (ADR 0005 §6, ADR 0006).
 * L'échec de paiement n'a volontairement aucune méthode : il n'applique aucune transition.
 */
class OrderPaymentService
{
    public function __construct(
        private readonly OrderTransitions $transitions,
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Confirme le paiement. Ordre de verrouillage constant : la commande d'abord (relue sous
     * SELECT … FOR UPDATE, son statut en mémoire pouvant être périmé), puis les produits.
     * - statut ≠ pending_payment sous verrou : AlreadyProcessed, sans transition ni effet de bord (idempotence) ;
     * - sinon « pay » si la garde l'autorise (l'abonné décrémente alors le stock et envoie l'e-mail dans la
     *   même transaction), « cancel » si un produit est indisponible (OutOfStock).
     * Aucune exception n'est levée pour une rupture : elle fermerait l'EntityManager.
     */
    public function confirm(Order $order): PaymentResult
    {
        return $this->entityManager->wrapInTransaction(function () use ($order): PaymentResult {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (OrderStatus::PendingPayment !== $order->getStatus()) {
                return PaymentResult::AlreadyProcessed;
            }

            $this->productRepository->lockForOrder($order);

            if ($this->transitions->can($order, OrderTransition::Pay)) {
                $this->transitions->apply($order, OrderTransition::Pay);

                return PaymentResult::Paid;
            }

            // Raison transmise au workflow : le client reçoit l'e-mail « annulée » (ADR 0011 §2).
            $this->transitions->apply($order, OrderTransition::Cancel, [CancellationReason::CONTEXT_KEY => CancellationReason::OutOfStock]);

            return PaymentResult::OutOfStock;
        });
    }

    /**
     * Abandon par le client : annule la commande sous verrou (aucun stock n'était réservé).
     *
     * @return bool false si la commande n'était plus en attente de paiement (déjà traitée) : rien n'est modifié
     */
    public function abandon(Order $order): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($order): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (OrderStatus::PendingPayment !== $order->getStatus()) {
                return false;
            }

            $this->transitions->apply($order, OrderTransition::Cancel, [CancellationReason::CONTEXT_KEY => CancellationReason::CustomerAbandoned]);

            return true;
        });
    }
}
