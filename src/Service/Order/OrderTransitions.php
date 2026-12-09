<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Entity\Order;
use App\Enum\OrderTransition;
use App\Service\Order\Exception\OrderTransitionException;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Point d'accès unique aux transitions du workflow « order_process ».
 * Ne fait jamais de flush() : l'appelant maîtrise la transaction.
 */
class OrderTransitions
{
    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $workflow,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function can(Order $order, OrderTransition $transition): bool
    {
        return $this->workflow->can($order, $transition->value);
    }

    /**
     * @param array<string, mixed> $context contexte transmis au workflow, relu par les abonnés via
     *                                     CompletedEvent::getContext() (ex. [CancellationReason::CONTEXT_KEY => …])
     *
     * @throws OrderTransitionException si la transition n'est pas possible
     */
    public function apply(Order $order, OrderTransition $transition, array $context = []): void
    {
        try {
            $this->workflow->apply($order, $transition->value, $context);
        } catch (NotEnabledTransitionException $e) {
            // Seules les raisons des gardes métier (en français) sont exposées. Le blocage
            // « marquage » de Symfony, en anglais, est remplacé par le message de repli.
            $reasons = [];
            foreach ($e->getTransitionBlockerList() as $blocker) {
                if (TransitionBlocker::BLOCKED_BY_MARKING === $blocker->getCode()) {
                    continue;
                }
                $reasons[] = $blocker->getMessage();
            }

            throw new OrderTransitionException(
                [] === $reasons
                    ? \sprintf('La transition « %s » est impossible depuis le statut « %s ».', $transition->value, $order->getStatus()->trans($this->translator, 'fr'))
                    : implode(' ', $reasons),
                $reasons,
                $e,
            );
        }
    }
}
