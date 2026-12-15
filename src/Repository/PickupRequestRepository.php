<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\PickupRequestFilter;
use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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

    /**
     * "Mes demandes": every request of the requester (drafts included), newest first, narrowed by the
     * filter. Dates are calendar days (wall-clock, as stored), both bounds inclusive. The items are
     * not joined: load them for a page with preloadItems().
     */
    public function createRequesterListQueryBuilder(User $requester, PickupRequestFilter $filter): QueryBuilder
    {
        // The payment (inverse one-to-one) is fetched in the same query: otherwise one query per row.
        $queryBuilder = $this->createQueryBuilder('request')
            ->addSelect('payment')
            ->leftJoin('request.payment', 'payment')
            ->andWhere('request.requester = :requester')
            ->setParameter('requester', $requester)
            ->orderBy('request.createdAt', 'DESC')
            ->addOrderBy('request.id', 'DESC');

        if (null !== $filter->status) {
            $queryBuilder->andWhere('request.status = :status')->setParameter('status', $filter->status);
        }
        if (null !== $filter->createdFrom) {
            $queryBuilder
                ->andWhere('request.createdAt >= :from')
                ->setParameter('from', new \DateTimeImmutable($filter->createdFrom->format('Y-m-d').' 00:00:00'), Types::DATETIME_IMMUTABLE);
        }
        if (null !== $filter->createdTo) {
            $queryBuilder
                ->andWhere('request.createdAt < :toExclusive')
                ->setParameter('toExclusive', new \DateTimeImmutable($filter->createdTo->format('Y-m-d').' 00:00:00 +1 day'), Types::DATETIME_IMMUTABLE);
        }
        if (null !== $filter->category) {
            $queryBuilder
                ->andWhere('EXISTS (SELECT 1 FROM '.PickupItem::class.' filtered_item WHERE filtered_item.pickupRequest = request AND filtered_item.deviceCategory = :category)')
                ->setParameter('category', $filter->category);
        }

        return $queryBuilder;
    }

    /**
     * Initialises, in one query whatever the number of requests, the items (with their category) of
     * requests already loaded: reading them afterwards costs nothing more.
     *
     * @param iterable<PickupRequest> $requests
     */
    public function preloadItems(iterable $requests): void
    {
        $ids = $this->idsOf($requests);
        if ([] === $ids) {
            return;
        }

        $this->createQueryBuilder('request')
            ->addSelect('item', 'category')
            ->leftJoin('request.items', 'item')
            ->leftJoin('item.deviceCategory', 'category')
            ->andWhere('request.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /**
     * Same for the availability slots, optionally only for the requests of one status (a list needs
     * the slots of its drafts only, to know where to resume). The query runs whenever there are
     * requests, so the query count never depends on the content.
     *
     * @param iterable<PickupRequest> $requests
     */
    public function preloadSlots(iterable $requests, ?PickupStatus $onlyStatus = null): void
    {
        $ids = $this->idsOf($requests);
        if ([] === $ids) {
            return;
        }

        $queryBuilder = $this->createQueryBuilder('request')
            ->addSelect('slot')
            ->leftJoin('request.availabilitySlots', 'slot')
            ->andWhere('request.id IN (:ids)')
            ->setParameter('ids', $ids);
        if (null !== $onlyStatus) {
            $queryBuilder->andWhere('request.status = :onlyStatus')->setParameter('onlyStatus', $onlyStatus);
        }
        $queryBuilder->getQuery()->getResult();
    }

    /**
     * @param iterable<PickupRequest> $requests
     *
     * @return list<int>
     */
    private function idsOf(iterable $requests): array
    {
        $ids = [];
        foreach ($requests as $request) {
            $ids[] = (int) $request->getId();
        }

        return $ids;
    }

    public function requesterHasRequests(User $requester): bool
    {
        return null !== $this->findOneBy(['requester' => $requester]);
    }

    public function referenceExists(string $reference): bool
    {
        return null !== $this->findOneBy(['reference' => $reference]);
    }
}
