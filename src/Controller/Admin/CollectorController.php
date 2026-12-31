<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Collector\CollectorReviewer;
use App\Collector\Exception\PayoutAccountNotReady;
use App\Collector\Exception\ReviewNotAllowed;
use App\Dto\CollectorProfileFilter;
use App\Dto\CollectorRejectionData;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Form\Admin\CollectorRejectionType;
use App\Form\Filter\CollectorProfileFilterType;
use App\Repository\CollectorProfileRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Collecteurs » (CDC §7.IV.C). Every decision ends on the profile page, with a message.
 */
#[Route('/admin/collectors')]
#[IsGranted('ROLE_ADMIN')]
final class CollectorController extends AbstractController
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly CollectorProfileRepository $profiles,
        private readonly CollectorReviewer $reviewer,
    ) {
    }

    #[Route('', name: 'app_admin_collector_index', methods: ['GET'])]
    public function index(Request $request, PaginatorInterface $paginator): Response
    {
        $filter = new CollectorProfileFilter();
        $filterForm = $this->createForm(CollectorProfileFilterType::class, $filter)->handleRequest($request);

        return $this->render('admin/collector/index.html.twig', [
            'filter_form' => $filterForm->createView(),
            'pagination' => $paginator->paginate(
                $this->profiles->createListQueryBuilder($filter),
                max(1, $request->query->getInt('page', 1)),
                self::PER_PAGE,
            ),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_collector_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(CollectorProfile $profile): Response
    {
        return $this->render('admin/collector/show.html.twig', ['profile' => $profile]);
    }

    #[Route('/{id}/approve', name: 'app_admin_collector_approve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function approve(Request $request, CollectorProfile $profile, #[CurrentUser] User $admin): Response
    {
        if (!$this->isCsrfTokenValid('collector_approve', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->reviewer->approve($profile, $admin);
            $this->addFlash('success', 'flash.collector.approved');
        } catch (ReviewNotAllowed) {
            $this->addFlash('error', 'flash.collector.already_processed');
        } catch (PayoutAccountNotReady) {
            $this->addFlash('error', 'flash.collector.payout_account_not_ready');
        }

        return $this->redirectToProfile($profile);
    }

    #[Route('/{id}/reject', name: 'app_admin_collector_reject', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function reject(Request $request, CollectorProfile $profile, #[CurrentUser] User $admin): Response
    {
        return $this->decideWithReason($request, $profile, $admin, AdminAction::Rejected);
    }

    #[Route('/{id}/withdraw', name: 'app_admin_collector_withdraw', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function withdraw(Request $request, CollectorProfile $profile, #[CurrentUser] User $admin): Response
    {
        return $this->decideWithReason($request, $profile, $admin, AdminAction::Withdrawn);
    }

    /** The page of the reason is the confirmation of the decision. */
    private function decideWithReason(Request $request, CollectorProfile $profile, User $admin, AdminAction $decision): Response
    {
        if (!$this->reviewer->isPossible($decision, $profile)) {
            $this->addFlash('error', 'flash.collector.already_processed');

            return $this->redirectToProfile($profile);
        }

        $data = new CollectorRejectionData();
        $form = $this->createForm(CollectorRejectionType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                if (AdminAction::Withdrawn === $decision) {
                    $this->reviewer->withdraw($profile, $admin, $data->reason);
                } else {
                    $this->reviewer->reject($profile, $admin, $data->reason);
                }
                $this->addFlash('success', 'flash.collector.'.$decision->value);
            } catch (ReviewNotAllowed) {
                $this->addFlash('error', 'flash.collector.already_processed');
            }

            return $this->redirectToProfile($profile);
        }

        return $this->render('admin/collector/reason.html.twig', [
            'profile' => $profile,
            'form' => $form,
            'decision' => $decision->value,
        ]);
    }

    private function redirectToProfile(CollectorProfile $profile): Response
    {
        return $this->redirectToRoute('app_admin_collector_show', ['id' => $profile->getId()], Response::HTTP_SEE_OTHER);
    }
}
