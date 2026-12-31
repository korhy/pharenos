<?php

declare(strict_types=1);

namespace App\Collector;

use App\Entity\CollectorProfile;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentGatewayUnavailable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Leads a collector to the Stripe pages of their payout account. Whether the account is ready only
 * changes on a signed webhook (RefreshPayoutAccountHandler).
 */
final readonly class PayoutAccountOnboarding
{
    public function __construct(
        private PaymentGatewayInterface $paymentGateway,
        private EntityManagerInterface $entityManager,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * Creates the account the first time, then always resumes the same one.
     *
     * @return string single-use URL of the hosted onboarding
     *
     * @throws PaymentGatewayUnavailable
     */
    public function start(CollectorProfile $profile): string
    {
        return $this->paymentGateway->createOnboardingLink(
            $profile->getPaymentAccountId() ?? $this->createAccount($profile),
            returnUrl: $this->url('app_collector_payout_account_return'),
            refreshUrl: $this->url('app_collector_payout_account_refresh'),
        );
    }

    /**
     * @return string single-use URL of the collector's Stripe space
     *
     * @throws PaymentGatewayUnavailable
     */
    public function dashboardUrl(CollectorProfile $profile): string
    {
        $accountId = $profile->getPaymentAccountId() ?? throw new \LogicException('The collector has no payout account.');

        return $this->paymentGateway->createDashboardLink($accountId, $this->url('app_collector_profile'));
    }

    /** Under a row lock: a double click waits, then finds the account of the first one. */
    private function createAccount(CollectorProfile $profile): string
    {
        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->refresh($profile, LockMode::PESSIMISTIC_WRITE);
            $accountId = $profile->getPaymentAccountId();
            if (null === $accountId) {
                $email = $profile->getUser()->getEmail();
                // Several environments share the same Stripe test account: the profile id alone could collide.
                $key = 'payout-account-'.hash('sha256', $profile->getId().'|'.$email.'|'.$profile->getAppliedAt()->getTimestamp());
                $accountId = $this->paymentGateway->createPayoutAccount($email, $key);
                $profile->attachPaymentAccount($accountId);
                $this->entityManager->flush();
            }
            $this->entityManager->commit();
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();
            throw $exception;
        }

        return $accountId;
    }

    private function url(string $route): string
    {
        return $this->urlGenerator->generate($route, referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
