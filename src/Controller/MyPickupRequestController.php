<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CancellationData;
use App\Dto\PickupRequestFilter;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Form\Filter\PickupRequestFilterType;
use App\Form\PickupCancellationType;
use App\PickupRequest\Exception\CancellationNotAllowed;
use App\PickupRequest\PickupRequestCanceller;
use App\PickupRequest\PickupRequestDraftEditor;
use App\PickupRequest\PickupRequestTimeline;
use App\Repository\PickupRequestRepository;
use App\Repository\StatusHistoryRepository;
use App\Security\Voter\PickupRequestVoter;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes demandes », the detail of a request and its cancellation (CDC §7.II.B and C), for the requester.
 */
#[Route('/requests')]
final class MyPickupRequestController extends AbstractController
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly PickupRequestRepository $pickupRequests,
        private readonly PickupRequestDraftEditor $draftEditor,
    ) {
    }

    #[Route('', name: 'app_pickup_request_index', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, PaginatorInterface $paginator): Response
    {
        $filter = new PickupRequestFilter();
        $form = $this->createForm(PickupRequestFilterType::class, $filter, ['requester' => $user])->handleRequest($request);
        if ($form->isSubmitted() && (!$form->get('from')->isValid() || !$form->get('to')->isValid())) {
            $filter->withoutDates();
        }

        $pagination = $paginator->paginate(
            $this->pickupRequests->createRequesterListQueryBuilder($user, $filter),
            max(1, $request->query->getInt('page', 1)),
            self::PER_PAGE,
        );
        $items = [];
        foreach ($pagination as $item) {
            if ($item instanceof PickupRequest) {
                $items[] = $item;
            }
        }
        $this->pickupRequests->preloadItems($items);
        $this->pickupRequests->preloadSlots($items, PickupStatus::Draft);

        $resumeSteps = [];
        foreach ($items as $item) {
            if ($item->isDraft()) {
                $resumeSteps[(int) $item->getId()] = $this->draftEditor->currentStep($item);
            }
        }

        return $this->render('pickup_request/index.html.twig', [
            // A view, not the form: an invalid filter is a 200 (the list stays displayed), not a 422.
            'filter_form' => $form->createView(),
            'pagination' => $pagination,
            'resume_steps' => $resumeSteps,
            'has_filters' => null !== $filter->status || null !== $filter->createdFrom || null !== $filter->createdTo || null !== $filter->category,
            'has_requests' => [] !== $items || $this->pickupRequests->requesterHasRequests($user),
        ]);
    }

    #[Route('/{id}', name: 'app_pickup_request_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PickupRequestVoter::VIEW, subject: 'pickupRequest')]
    public function show(PickupRequest $pickupRequest, StatusHistoryRepository $histories, PickupRequestTimeline $timeline): Response
    {
        if ($pickupRequest->isDraft()) {
            return $this->redirectToRoute('app_pickup_request_'.$this->draftEditor->currentStep($pickupRequest), ['id' => $pickupRequest->getId()]);
        }

        $this->pickupRequests->preloadItems([$pickupRequest]);
        $this->pickupRequests->preloadSlots([$pickupRequest]);

        return $this->render('pickup_request/show.html.twig', [
            'pickup_request' => $pickupRequest,
            'timeline' => $timeline->build($pickupRequest->getStatus(), $histories->findForRequest($pickupRequest)),
        ]);
    }

    /** The page of the reason is the confirmation of the cancellation. */
    #[Route('/{id}/cancel', name: 'app_pickup_request_cancel', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PickupRequestVoter::VIEW, subject: 'pickupRequest')]
    public function cancel(Request $request, PickupRequest $pickupRequest, PickupRequestCanceller $canceller): Response
    {
        if (!$this->isGranted(PickupRequestVoter::CANCEL, $pickupRequest)) {
            $this->addFlash('error', 'flash.pickup_request.not_cancellable');

            return $this->redirectToDetail($pickupRequest);
        }

        $data = new CancellationData();
        $form = $this->createForm(PickupCancellationType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $canceller->cancel($pickupRequest, $data->reason);
                $this->addFlash('success', 'flash.pickup_request.cancelled');
            } catch (CancellationNotAllowed) {
                $this->addFlash('error', 'flash.pickup_request.not_cancellable');
            }

            return $this->redirectToDetail($pickupRequest);
        }

        return $this->render('pickup_request/cancel.html.twig', [
            'pickup_request' => $pickupRequest,
            'form' => $form,
        ]);
    }

    private function redirectToDetail(PickupRequest $pickupRequest): Response
    {
        return $this->redirectToRoute('app_pickup_request_show', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
    }
}
