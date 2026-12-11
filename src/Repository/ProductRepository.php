<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Catalog\CatalogQuery;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\ProductSort;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs du catalogue, filtrés, triés et paginés.
     *
     * @return array{0: list<Product>, 1: int} [produits de la page, total]
     */
    public function searchCatalog(CatalogQuery $query, int $perPage): array
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.active = true');

        if (null !== $query->famille) {
            $qb->andWhere('p.family = :family')->setParameter('family', $query->famille);
        }
        if (null !== $query->categorie && '' !== $query->categorie) {
            $qb->andWhere('c.slug = :category')->setParameter('category', $query->categorie);
        }

        match ($query->tri) {
            ProductSort::PriceAsc => $qb->orderBy('p.priceInCents', 'ASC'),
            ProductSort::PriceDesc => $qb->orderBy('p.priceInCents', 'DESC'),
            ProductSort::Newest => $qb->orderBy('p.createdAt', 'DESC'),
        };
        // Ordre stable pour la pagination.
        $qb->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($query->page - 1) * $perPage)
            ->setMaxResults($perPage);

        $paginator = new Paginator($qb, true);

        return [iterator_to_array($paginator, false), count($paginator)];
    }

    /**
     * Produits correspondant à une liste d'UUID, en une seule requête (colonnes BINARY(16)).
     *
     * @param list<Uuid> $uuids
     *
     * @return list<Product>
     */
    public function findByUuids(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $uuid): string => $uuid->toBinary(), $uuids), ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();
    }

    /**
     * Comme findByUuids() mais relit les colonnes en base (HINT_REFRESH), sans se fier à l'identity map.
     *
     * @param list<Uuid> $uuids
     *
     * @return list<Product>
     */
    public function findByUuidsFresh(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $uuid): string => $uuid->toBinary(), $uuids), ArrayParameterType::BINARY)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * Verrouille (SELECT … FOR UPDATE) et relit les produits des lignes d'une commande, triés par id
     * pour un ordre de verrouillage constant (pas d'interblocage). À appeler dans une transaction.
     *
     * @return list<Product>
     */
    public function lockForOrder(Order $order): array
    {
        $ids = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null !== $product) {
                $ids[$product->getId()->toRfc4122()] = $product->getId()->toBinary();
            }
        }
        if ([] === $ids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_values($ids), ArrayParameterType::BINARY)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * Décrément atomique du stock : renvoie false (rien n'est modifié) si le stock est insuffisant.
     * L'UPDATE DQL ne met pas à jour l'identity map : faire refresh() des entités déjà chargées.
     */
    public function decrementStock(Uuid $id, int $quantity): bool
    {
        return 1 === (int) $this->createQueryBuilder('p')
            ->update()
            ->set('p.stock', 'p.stock - :quantity')
            ->where('p.id = :id')
            ->andWhere('p.stock >= :quantity')
            ->setParameter('quantity', $quantity)
            ->setParameter('id', $id->toBinary(), ParameterType::BINARY)
            ->getQuery()
            ->execute();
    }

    /**
     * Produits actifs et en stock les plus récents (page d'accueil).
     *
     * @return list<Product>
     */
    public function findLatestActive(int $limit): array
    {
        // Catégorie jointe : affichée en repli de la marque sur la carte, sans requête par produit (ADR 0013 § 5).
        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.active = true')
            ->andWhere('p.stock > 0')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Produits portant ces noms de fichier image, en une requête (page « Crédits photos », ADR 0013 § 5).
     * Si plusieurs produits partagent un fichier, le premier trouvé l'emporte.
     *
     * @param list<string> $filenames
     *
     * @return array<string, Product> [nom de fichier => produit]
     */
    public function findByImageFilenames(array $filenames): array
    {
        if ([] === $filenames) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->andWhere('p.imageFilename IN (:files)')
            ->setParameter('files', $filenames, ArrayParameterType::STRING)
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();

        $byFile = [];
        foreach ($products as $product) {
            $file = $product->getImageFilename();
            if (null !== $file && !isset($byFile[$file])) {
                $byFile[$file] = $product;
            }
        }

        return $byFile;
    }
}
