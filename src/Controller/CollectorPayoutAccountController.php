<?php

declare(strict_types=1);

namespace App\Controller;

use App\Collector\PayoutAccountOnboarding;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\PayoutAccountStatus;
use App\Payment\PaymentGatewayUnavailable;
use App\Repository\CollectorProfileRepository;
use App\Security\Voter\CollectorProfileVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * « Compte de paiement » of the collector profile (CDC §7.III.A). Like the profile, always the one of
 * the logged-in account: no identifier in the URLs.
 */
#[Route('/collector/payout-account', name: 'app_collector_payout_account_')]
final class CollectorPayoutAccountController extends AbstractController
{
    public function __construct(
        private readonly CollectorProfileRepository $profiles,
        private readonly PayoutAccountOnboarding $onboarding,
        private readonly RateLimiterFactoryInterface $payoutAccountLimiter,
    ) {
    }

    #[Route('', name: 'start', methods: ['POST'])]
    #[IsCsrfTokenValid('collector_payout_account')]
    public function start(#[CurrentUser] User $user): Response
    {
        return $this->redirectToStripe($user, $this->onboarding->start(...));
    }

    #[Route('/dashboard', name: 'dashboard', methods: ['POST'])]
    #[IsCsrfTokenValid('collector_payout_account')]
    public function dashboard(#[CurrentUser] User $user): Response
    {
        return $this->redirectToStripe($user, $this->onboarding->dashboardUrl(...), readyOnly: true);
    }

    /** Read-only: Stripe also comes here when the collector leaves the onboarding halfway. */
    #[Route('/return', name: 'return', methods: ['GET'])]
    public function comeBack(#[CurrentUser] User $user): Response
    {
        return $this->backFromStripe($user, 'flash.payout_account.returned');
    }

    /** No new link here: Stripe also sends rejected accounts to this address, redirecting them would loop. */
    #[Route('/refresh', name: 'refresh', methods: ['GET'])]
    public function refresh(#[CurrentUser] User $user): Response
    {
        return $this->backFromStripe($user, 'flash.payout_account.link_expired');
    }

    private function backFromStripe(User $user, string $message): Response
    {
        if (null === $this->profiles->findOneByUser($user)) {
            return $this->redirectToRoute('app_collector_apply');
        }
        $this->addFlash('info', $message);

        return $this->backToProfile();
    }

    /**
     * @param \Closure(CollectorProfile): string $link
     */
    private function redirectToStripe(User $user, \Closure $link, bool $readyOnly = false): Response
    {
        $profile = $this->profiles->findOneByUser($user);
        if (null === $profile) {
            return $this->redirectToRoute('app_collector_apply', status: Response::HTTP_SEE_OTHER);
        }
        $this->denyAccessUnlessGranted(CollectorProfileVoter::MANAGE_PAYOUT_ACCOUNT, $profile);
        if ($readyOnly && PayoutAccountStatus::Ready !== $profile->getPayoutAccountStatus()) {
            return $this->backToProfile();
        }

        if (!$this->payoutAccountLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            $this->addFlash('error', 'flash.too_many_attempts');

            return $this->backToProfile();
        }

        try {
            return $this->redirect($link($profile), Response::HTTP_SEE_OTHER);
        } catch (PaymentGatewayUnavailable) {
            $this->addFlash('error', 'flash.payout_account.unavailable');

            return $this->backToProfile();
        }
    }

    private function backToProfile(): RedirectResponse
    {
        return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
    }
}
