<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PickupRequest>
 */
class PickupRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PickupRequest::class);
    }

    /**
     * Requests that count towards the cap of 5: published, accepted, collected, deposited.
     */
    public function countOpenByRequester(User $requester): int
    {
        $open = array_values(array_filter(PickupStatus::cases(), static fn (PickupStatus $status): bool => $status->isOpen()));

        return (int) $this->createQueryBuilder('request')
            ->select('COUNT(request.id)')
            ->andWhere('request.requester = :requester')
            ->andWhere('request.status IN (:open)')
            ->setParameter('requester', $requester)
            ->setParameter('open', $open)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The requester's drafts, newest first, with their items and slots (one query, no N+1).
     *
     * @return list<PickupRequest>
     */
    public function findDraftsOfRequester(User $requester): array
    {
        /** @var list<PickupRequest> $drafts */
        $drafts = $this->createQueryBuilder('request')
            ->addSelect('item', 'slot')
            ->leftJoin('request.items', 'item')
            ->leftJoin('request.availabilitySlots', 'slot')
            ->andWhere('request.requester = :requester')
            ->andWhere('request.status = :draft')
            ->setParameter('requester', $requester)
            ->setParameter('draft', PickupStatus::Draft)
            ->orderBy('request.createdAt', 'DESC')
            ->addOrderBy('request.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $drafts;
    }

    public function referenceExists(string $reference): bool
    {
        return null !== $this->findOneBy(['reference' => $reference]);
    }
}
