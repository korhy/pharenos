<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\CollectionPointFilter;
use App\Entity\CollectionPoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CollectionPoint>
 */
class CollectionPointRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CollectionPoint::class);
    }

    /**
     * The admin list: search on name or city, optional type, sorted by name. The list shows no
     * relation, so no join is needed.
     */
    public function createListQueryBuilder(?CollectionPointFilter $filter = null): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('point')->orderBy('point.name', 'ASC')->addOrderBy('point.id', 'ASC');

        if (null === $filter) {
            return $queryBuilder;
        }

        $query = trim((string) $filter->query);
        if ('' !== $query) {
            $queryBuilder
                ->andWhere('point.name LIKE :query OR point.city LIKE :query')
                ->setParameter('query', '%'.addcslashes($query, '%_\\').'%');
        }
        if (null !== $filter->type) {
            $queryBuilder->andWhere('point.type = :type')->setParameter('type', $filter->type);
        }

        return $queryBuilder;
    }

    public function save(CollectionPoint $point): void
    {
        $this->getEntityManager()->persist($point);
        $this->getEntityManager()->flush();
    }
}
