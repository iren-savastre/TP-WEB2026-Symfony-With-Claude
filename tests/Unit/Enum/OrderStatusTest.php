<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function libelles(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, 'Panier'];
        yield 'pending_payment' => [OrderStatus::PendingPayment, 'En attente de paiement'];
        yield 'paid' => [OrderStatus::Paid, 'Payée'];
        yield 'shipped' => [OrderStatus::Shipped, 'Expédiée'];
        yield 'cancelled' => [OrderStatus::Cancelled, 'Annulée'];
        yield 'refunded' => [OrderStatus::Refunded, 'Remboursée'];
    }

    #[DataProvider('libelles')]
    public function testLeLibelleFrancaisCorrespondAuStatut(OrderStatus $statut, string $attendu): void
    {
        self::assertSame($attendu, $statut->label());
    }

    public function testTousLesStatutsOntUnLibelleTeste(): void
    {
        self::assertCount(\count(OrderStatus::cases()), iterator_to_array(self::libelles()), 'Chaque statut doit avoir un libellé testé.');
    }
}
