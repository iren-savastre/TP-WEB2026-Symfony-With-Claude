<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Repository\ProductRepository;
use App\Service\Order\Exception\InsufficientStockException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.shop_email%')]
        private readonly string $shopEmail,
        #[Autowire('%app.shop_name%')]
        private readonly string $shopName,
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

        // Langue de la commande (et non celle de la requête courante) : BodyRenderer rend le gabarit dans
        // cette locale, y compris dans le worker (ADR 0008 §7).
        $locale = $order->getLocale()->value;

        $this->mailer->send(
            (new TemplatedEmail())
                ->locale($locale)
                ->from(new Address($this->shopEmail, $this->shopName))
                ->to($order->getCustomerEmail())
                ->subject($this->translator->trans('order_confirmation.subject', ['reference' => $order->getReference()], 'emails', $locale))
                ->htmlTemplate('emails/order_confirmation.html.twig')
                ->textTemplate('emails/order_confirmation.txt.twig')
                ->context(['order' => $order, 'shopName' => $this->shopName]),
        );
    }
}
