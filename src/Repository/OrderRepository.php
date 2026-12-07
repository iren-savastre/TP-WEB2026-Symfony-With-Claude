<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes en attente de paiement d'un client.
     * Avec $forUpdate (dans une transaction uniquement) : SELECT … FOR UPDATE et relecture des colonnes,
     * pour sérialiser deux checkouts concurrents du même client.
     *
     * @return list<Order>
     */
    public function findPendingPaymentForUser(User $user, bool $forUpdate = false): array
    {
        $query = $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->andWhere('o.status = :status')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('status', OrderStatus::PendingPayment)
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery();

        if ($forUpdate) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getResult();
    }

    /**
     * Historique d'un client (paniers exclus), plus récentes d'abord, lignes chargées par jointure.
     *
     * @return list<Order>
     */
    public function findForCustomer(User $user): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('i')
            ->leftJoin('o.items', 'i')
            ->andWhere('o.user = :user')
            ->andWhere('o.status != :cart')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('cart', OrderStatus::Cart)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->addOrderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Adresse de livraison de la dernière commande du client (pour pré-remplir le checkout). */
    public function findLastShippingAddressFor(User $user): ?ShippingAddress
    {
        $orders = $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->andWhere('o.shippingAddress.fullName IS NOT NULL')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ([] === $orders ? null : $orders[0]->getShippingAddress());
    }
}
