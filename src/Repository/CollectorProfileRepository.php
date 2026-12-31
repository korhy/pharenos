<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CollectorProfile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CollectorProfile>
 */
class CollectorProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CollectorProfile::class);
    }

    /** @phpstan-impure a concurrent request may insert the profile between two calls */
    public function findOneByUser(User $user): ?CollectorProfile
    {
        return $this->findOneBy(['user' => $user]);
    }

    public function findOneByPaymentAccountId(string $accountId): ?CollectorProfile
    {
        return $this->findOneBy(['paymentAccountId' => $accountId]);
    }
}
