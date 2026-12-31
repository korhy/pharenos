<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RefreshPayoutAccount;
use App\Payment\PaymentGatewayInterface;
use App\Repository\CollectorProfileRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the account from Stripe instead of trusting the event: events may arrive in any order. The row
 * lock covers the reading, so that two workers cannot store an older state last.
 */
#[AsMessageHandler]
final readonly class RefreshPayoutAccountHandler
{
    public function __construct(
        private CollectorProfileRepository $profiles,
        private PaymentGatewayInterface $paymentGateway,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(RefreshPayoutAccount $message): void
    {
        $profile = $this->profiles->findOneByPaymentAccountId($message->accountId);
        if (null === $profile) {
            return;
        }

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($profile, $message): void {
            $entityManager->refresh($profile, LockMode::PESSIMISTIC_WRITE);
            $profile->setPayoutsEnabled($this->paymentGateway->isPayoutAccountReady($message->accountId));
        });
    }
}
