<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Psr\Clock\ClockInterface;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

/**
 * Seul écrivain du statut de commande (ADR 0004) : appelle la méthode privée Order::changeStatus()
 * par une fermeture liée à la portée de la classe. N'émet aucun événement et ne valide aucune transition.
 */
final class OrderStatusMarkingStore implements MarkingStoreInterface
{
    private static ?\Closure $writer = null;

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function getMarking(object $subject): Marking
    {
        $this->assertOrder($subject);

        return new Marking([$subject->getStatus()->value => 1]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $this->assertOrder($subject);

        $places = array_keys($marking->getPlaces());
        if (1 !== \count($places)) {
            throw new \LogicException(\sprintf('Une commande occupe exactement une place, %d reçue(s).', \count($places)));
        }

        $status = OrderStatus::from((string) $places[0]);
        (self::$writer ??= \Closure::bind(
            static function (Order $order, OrderStatus $status, \DateTimeImmutable $at): void {
                $order->changeStatus($status, $at);
            },
            null,
            Order::class,
        ))($subject, $status, \DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    /** @phpstan-assert Order $subject */
    private function assertOrder(object $subject): void
    {
        if (!$subject instanceof Order) {
            throw new \InvalidArgumentException(\sprintf('Le sujet doit être une %s, %s reçu.', Order::class, $subject::class));
        }
    }
}
