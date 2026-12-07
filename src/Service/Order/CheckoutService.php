<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Dto\Checkout\CheckoutData;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderTransition;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\Order\Exception\CartChangedException;
use App\Service\Order\Exception\EmptyCartException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Passage de commande : transforme le panier en session en commande « pending_payment ».
 * Ne vide pas le panier (il l'est après un paiement réussi, ADR 0005).
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $cart,
        private readonly ProductRepository $productRepository,
        private readonly OrderRepository $orderRepository,
        private readonly OrderTransitions $transitions,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Données initiales du formulaire : adresse de la dernière commande et total actuel du panier. */
    public function buildCheckoutData(User $user): CheckoutData
    {
        $data = new CheckoutData();
        $address = $this->orderRepository->findLastShippingAddressFor($user);
        if (null !== $address) {
            $data->prefill($address);
        } else {
            $data->fullName = trim($user->getFirstName().' '.$user->getLastName());
        }
        $data->expectedTotalInCents = $this->cart->buildView()->subtotalInCents;

        return $data;
    }

    /**
     * @throws EmptyCartException    panier vide
     * @throws CartChangedException  produit retiré, stock insuffisant ou total différent de celui affiché
     */
    public function placeOrder(User $user, CheckoutData $data): Order
    {
        // Tous les contrôles qui peuvent échouer précèdent la transaction : une exception dans
        // wrapInTransaction() fermerait l'EntityManager (ADR 0005).
        $quantities = $this->cart->getQuantities();
        if ([] === $quantities) {
            throw new EmptyCartException();
        }

        $products = [];
        foreach ($this->productRepository->findByUuidsFresh(array_map(Uuid::fromString(...), array_keys($quantities))) as $product) {
            $products[$product->getId()->toRfc4122()] = $product;
        }

        $order = new Order();
        $order->setUser($user);
        $order->setCustomerEmail($user->getEmail());
        $order->setShippingAddress($data->toShippingAddress());

        $problems = [];
        foreach ($quantities as $key => $quantity) {
            $product = $products[$key] ?? null;
            if (null === $product || !$product->isActive() || $product->getStock() <= 0) {
                $problems[] = null === $product
                    ? "Un article n'est plus disponible."
                    : \sprintf('« %s » n\'est plus disponible.', $product->getName());
            } elseif ($quantity > $product->getStock()) {
                $problems[] = \sprintf('« %s » n\'est disponible qu\'en %d exemplaire(s).', $product->getName(), $product->getStock());
            } elseif ($quantity > CartService::MAX_QUANTITY_PER_LINE) {
                $problems[] = \sprintf('« %s » est limité à %d exemplaires par commande.', $product->getName(), CartService::MAX_QUANTITY_PER_LINE);
            } else {
                $order->addItem($product, $quantity);
            }
        }
        if ([] !== $problems) {
            throw new CartChangedException($problems);
        }

        if ($order->getTotalInCents() !== $data->expectedTotalInCents) {
            throw new CartChangedException(['Le total de votre panier a changé depuis son affichage : vérifiez le nouveau montant avant de valider.']);
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $order): void {
            // Un seul paiement en attente par client : les précédentes sont annulées (aucun stock réservé).
            // Lecture sous verrou : deux checkouts concurrents du même client sont sérialisés.
            foreach ($this->orderRepository->findPendingPaymentForUser($user, true) as $pending) {
                $this->transitions->apply($pending, OrderTransition::Cancel);
            }

            $this->entityManager->persist($order);
            $this->transitions->apply($order, OrderTransition::Checkout);
        });

        return $order;
    }
}
