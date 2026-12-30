<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\DeviceCategoryFilter;
use App\Entity\DeviceCategory;
use App\Entity\PickupItem;
use App\Entity\User;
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

    /**
     * The categories present in the requester's requests (deactivated ones included), by name.
     *
     * @return list<DeviceCategory>
     */
    public function findUsedByRequester(User $requester): array
    {
        /** @var list<DeviceCategory> $categories */
        $categories = $this->createQueryBuilder('category')
            ->andWhere('EXISTS (SELECT 1 FROM '.PickupItem::class.' item JOIN item.pickupRequest request WHERE item.deviceCategory = category AND request.requester = :requester)')
            ->setParameter('requester', $requester)
            ->orderBy('category.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $categories;
    }

    public function save(DeviceCategory $category): void
    {
        $this->getEntityManager()->persist($category);
        $this->getEntityManager()->flush();
    }
}
