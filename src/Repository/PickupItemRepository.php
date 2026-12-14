<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PickupItem>
 */
class PickupItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PickupItem::class);
    }

    /**
     * The devices of a request, with their category (one query).
     *
     * @return list<PickupItem>
     */
    public function findByRequest(PickupRequest $request): array
    {
        /** @var list<PickupItem> $items */
        $items = $this->createQueryBuilder('item')
            ->addSelect('category')
            ->join('item.deviceCategory', 'category')
            ->andWhere('IDENTITY(item.pickupRequest) = :request')
            ->setParameter('request', $request->getId())
            ->orderBy('item.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $items;
    }
}
