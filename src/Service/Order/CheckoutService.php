<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Dto\Checkout\CheckoutData;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\CancellationReason;
use App\Enum\OrderTransition;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\Order\Exception\CartChangedException;
use App\Service\Order\Exception\EmailNotVerifiedException;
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
     * @param AppLocale $locale langue de la requête, figée dans la commande (e-mails ultérieurs)
     *
     * @throws EmailNotVerifiedException adresse e-mail du compte non vérifiée (avant toute écriture)
     * @throws EmptyCartException    panier vide
     * @throws CartChangedException  produit retiré, stock insuffisant ou total différent de celui affiché
     */
    public function placeOrder(User $user, CheckoutData $data, AppLocale $locale = AppLocale::Fr): Order
    {
        // Adresse non vérifiée : aucune écriture ni aucun e-mail de commande vers une adresse non prouvée (ADR 0012 §2).
        if (!$user->isEmailVerified()) {
            throw new EmailNotVerifiedException();
        }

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

        $order = new Order($locale);
        $order->setUser($user);
        $order->setCustomerEmail($user->getEmail());
        $order->setShippingAddress($data->toShippingAddress());

        /** @var list<array{key: string, parameters: array<string, int|string>}> $problems */
        $problems = [];
        foreach ($quantities as $key => $quantity) {
            $product = $products[$key] ?? null;
            if (null === $product || !$product->isActive() || $product->getStock() <= 0) {
                $problems[] = null === $product
                    ? ['key' => 'flash.checkout.problem.unavailable', 'parameters' => []]
                    : ['key' => 'flash.checkout.problem.product_unavailable', 'parameters' => ['name' => $product->getNameIn($locale)]];
            } elseif ($quantity > $product->getStock()) {
                $problems[] = ['key' => 'flash.checkout.problem.limited_stock', 'parameters' => ['name' => $product->getNameIn($locale), 'count' => $product->getStock()]];
            } elseif ($quantity > CartService::MAX_QUANTITY_PER_LINE) {
                $problems[] = ['key' => 'flash.checkout.problem.max_quantity', 'parameters' => ['name' => $product->getNameIn($locale), 'count' => CartService::MAX_QUANTITY_PER_LINE]];
            } else {
                $order->addItem($product, $quantity);
            }
        }
        if ([] !== $problems) {
            throw new CartChangedException($problems);
        }

        if ($order->getTotalInCents() !== $data->expectedTotalInCents) {
            throw new CartChangedException([['key' => 'flash.checkout.problem.total_changed', 'parameters' => []]]);
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $order): void {
            // Un seul paiement en attente par client : les précédentes sont annulées (aucun stock réservé).
            // Lecture sous verrou : deux checkouts concurrents du même client sont sérialisés.
            foreach ($this->orderRepository->findPendingPaymentForUser($user, true) as $pending) {
                $this->transitions->apply($pending, OrderTransition::Cancel, [CancellationReason::CONTEXT_KEY => CancellationReason::Superseded]);
            }

            $this->entityManager->persist($order);
            $this->transitions->apply($order, OrderTransition::Checkout);
        });

        return $order;
    }
}
