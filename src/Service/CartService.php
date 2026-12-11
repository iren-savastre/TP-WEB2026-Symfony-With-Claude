<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Enum\AppLocale;
use App\Repository\ProductRepository;
use App\Service\Cart\CartLine;
use App\Service\Cart\CartView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Panier stocké en session : uniquement des paires [uuid du produit (RFC 4122) => quantité].
 */
class CartService
{
    private const SESSION_KEY = 'cart';

    /** Quantité maximale par ligne (alignée sur OrderItem::snapshot(), ADR 0006). */
    public const int MAX_QUANTITY_PER_LINE = 99;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * Ajoute des exemplaires (cumulés à la quantité existante, plafonnés au stock).
     *
     * @return int quantité totale de ce produit dans le panier après l'opération (0 si indisponible)
     */
    public function add(Product|Uuid $product, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être supérieure ou égale à 1.');
        }

        $product = $this->resolve($product);
        if (null === $product) {
            return 0;
        }

        $current = $this->getQuantities()[$product->getId()->toRfc4122()] ?? 0;

        return $this->setQuantity($product, $current + $quantity);
    }

    /**
     * Fixe la quantité (0 ou moins : suppression), plafonnée au stock.
     *
     * @return int quantité effectivement enregistrée (0 si retiré)
     */
    public function setQuantity(Product|Uuid $product, int $quantity): int
    {
        $uuid = $product instanceof Product ? $product->getId() : $product;
        $key = $uuid->toRfc4122();

        if ($quantity <= 0) {
            $this->remove($uuid);

            return 0;
        }

        $product = $this->resolve($product);
        if (null === $product || !$product->isActive() || $product->getStock() <= 0) {
            $this->remove($uuid);

            return 0;
        }

        $quantity = min($quantity, $product->getStock(), self::MAX_QUANTITY_PER_LINE);
        $quantities = $this->getQuantities();
        $quantities[$key] = $quantity;
        $this->save($quantities);

        return $quantity;
    }

    public function remove(Product|Uuid $product): void
    {
        $key = ($product instanceof Product ? $product->getId() : $product)->toRfc4122();
        $quantities = $this->getQuantities();
        unset($quantities[$key]);
        $this->save($quantities);
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    /**
     * @return array<string, int> [uuid => quantité], entrées invalides écartées
     */
    public function getQuantities(): array
    {
        $raw = $this->requestStack->getSession()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        $quantities = [];
        foreach ($raw as $key => $quantity) {
            if (\is_string($key) && Uuid::isValid($key) && \is_int($quantity) && $quantity > 0) {
                $quantities[$key] = $quantity;
            }
        }

        return $quantities;
    }

    /** Nombre total d'articles (somme des quantités), sans requête SQL. */
    public function count(): int
    {
        return array_sum($this->getQuantities());
    }

    /**
     * Construit la vue détaillée en une seule requête SQL, et nettoie la session :
     * produit introuvable, inactif ou épuisé => retiré ; quantité > stock => plafonnée.
     */
    public function buildView(): CartView
    {
        $quantities = $this->getQuantities();
        if ([] === $quantities) {
            return new CartView([], 0, 0);
        }

        // Noms dans la langue de la requête (sous /{_locale}/_components pour les Live Components), « fr » hors requête (ADR 0013 § 5).
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? AppLocale::Fr->value;

        $products = [];
        foreach ($this->productRepository->findByUuids(array_map(Uuid::fromString(...), array_keys($quantities))) as $product) {
            $products[$product->getId()->toRfc4122()] = $product;
        }

        $lines = [];
        /** @var list<TranslatableMessage> $messages */
        $messages = [];
        $clean = [];
        $subtotal = 0;
        $itemCount = 0;

        foreach ($quantities as $key => $quantity) {
            $product = $products[$key] ?? null;
            if (null === $product || !$product->isActive() || $product->getStock() <= 0) {
                $messages[] = null === $product
                    ? new TranslatableMessage('cart.adjust.removed')
                    : new TranslatableMessage('cart.adjust.removed_named', ['name' => $product->getNameIn($locale)]);
                continue;
            }

            if ($quantity > self::MAX_QUANTITY_PER_LINE && $product->getStock() > self::MAX_QUANTITY_PER_LINE) {
                $quantity = self::MAX_QUANTITY_PER_LINE;
                $messages[] = new TranslatableMessage('cart.adjust.capped_max', ['name' => $product->getNameIn($locale), 'count' => $quantity]);
            } elseif ($quantity > $product->getStock()) {
                $quantity = $product->getStock();
                $messages[] = new TranslatableMessage('cart.adjust.capped_stock', ['name' => $product->getNameIn($locale), 'count' => $quantity]);
            }

            $lineTotal = $product->getPriceInCents() * $quantity;
            $lines[] = new CartLine($product, $quantity, $lineTotal);
            $clean[$key] = $quantity;
            $subtotal += $lineTotal;
            $itemCount += $quantity;
        }

        if ($clean !== $quantities) {
            $this->save($clean);
        }

        return new CartView($lines, $subtotal, $itemCount, $messages);
    }

    private function resolve(Product|Uuid $product): ?Product
    {
        return $product instanceof Product ? $product : $this->productRepository->find($product);
    }

    /** @param array<string, int> $quantities */
    private function save(array $quantities): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $quantities) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $quantities);
    }
}
