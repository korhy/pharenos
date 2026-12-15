<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StatusHistory>
 */
class StatusHistoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StatusHistory::class);
    }

    /**
     * The transitions of a request, oldest first.
     *
     * @return list<StatusHistory>
     */
    public function findForRequest(PickupRequest $request): array
    {
        /** @var list<StatusHistory> $rows */
        $rows = $this->createQueryBuilder('history')
            ->andWhere('history.pickupRequest = :request')
            ->setParameter('request', $request)
            ->orderBy('history.createdAt', 'ASC')
            ->addOrderBy('history.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }
}
