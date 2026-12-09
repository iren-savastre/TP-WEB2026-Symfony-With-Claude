<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\OrderEmail;
use App\Repository\ProductRepository;
use App\Service\Order\Exception\InsufficientStockException;
use App\Service\Order\OrderMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Après la transition « pay » (dans la transaction ouverte par OrderPaymentService::confirm()) :
 * décrémente les stocks puis envoie l'e-mail de confirmation (mis en file Messenger, donc annulé
 * avec la transaction en cas d'échec).
 */
final class OrderPaidSubscriber
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderMailer $orderMailer,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.pay')]
    public function onPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product || !$this->productRepository->decrementStock($product->getId(), $item->getQuantity())) {
                throw new InsufficientStockException($item->getProductName());
            }
            // L'UPDATE DQL contourne l'identity map : on relit le stock de l'entité en mémoire.
            $this->entityManager->refresh($product);
        }

        $this->orderMailer->send($order, OrderEmail::Confirmation);
    }
}
