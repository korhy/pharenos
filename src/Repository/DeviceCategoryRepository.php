<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\DeviceCategoryFilter;
use App\Entity\DeviceCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DeviceCategory>
 */
class DeviceCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceCategory::class);
    }

    /**
     * The admin list: searched by name (case-insensitive through the column collation), sorted by name.
     */
    public function createListQueryBuilder(?DeviceCategoryFilter $filter = null): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('category')->orderBy('category.name', 'ASC');

        $query = null === $filter ? '' : trim((string) $filter->query);
        if ('' !== $query) {
            $queryBuilder
                ->andWhere('category.name LIKE :query')
                ->setParameter('query', '%'.addcslashes($query, '%_\\').'%');
        }

        return $queryBuilder;
    }

    public function save(DeviceCategory $category): void
    {
        $this->getEntityManager()->persist($category);
        $this->getEntityManager()->flush();
    }
}
