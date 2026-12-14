<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutData;
use App\Dto\ItemsData;
use App\Dto\LocationData;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Form\CheckoutType;
use App\Form\PickupItemsType;
use App\Form\PickupLocationType;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Payment\CheckoutStarter;
use App\Payment\Exception\CheckoutRefused;
use App\Payment\PaymentGatewayUnavailable;
use App\PickupRequest\Exception\DraftNoLongerEditable;
use App\PickupRequest\PickupRequestDraftEditor;
use App\Repository\PickupRequestRepository;
use App\Security\Voter\PickupRequestVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Nouvelle demande » (CDC §7.II.A): three steps on a draft, then the hosted payment. Access to a
 * request always goes through PickupRequestVoter; the logic lives in the services.
 */
#[Route('/requests')]
final class PickupRequestController extends AbstractController
{
    public function __construct(
        private readonly PickupRequestDraftEditor $draftEditor,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/new', name: 'app_pickup_request_new', methods: ['GET', 'POST'])]
    public function new(Request $request, PickupRequestRepository $pickupRequests): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isGranted(PickupRequestVoter::CREATE, $user)) {
            return $this->render('pickup_request/verify_email_required.html.twig');
        }

        $form = $this->createForm(PickupItemsType::class, ItemsData::blank())->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var ItemsData $data */
            $data = $form->getData();
            $draft = $this->draftEditor->createFromItems($user, $data);

            return $this->redirectToRoute('app_pickup_request_location', ['id' => $draft->getId()], Response::HTTP_SEE_OTHER);
        }

        $drafts = [];
        foreach ($pickupRequests->findDraftsOfRequester($user) as $draft) {
            $drafts[] = ['request' => $draft, 'step' => $this->draftEditor->currentStep($draft)];
        }

        return $this->render('pickup_request/new.html.twig', ['form' => $form, 'drafts' => $drafts], $this->formResponse($form));
    }

    #[Route('/{id}/items', name: 'app_pickup_request_items', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PickupRequestVoter::EDIT_DRAFT, subject: 'pickupRequest')]
    public function items(Request $request, PickupRequest $pickupRequest): Response
    {
        $form = $this->createForm(PickupItemsType::class, ItemsData::fromRequest($pickupRequest))->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var ItemsData $data */
            $data = $form->getData();
            try {
                $this->draftEditor->updateItems($pickupRequest, $data);

                return $this->redirectToRoute('app_pickup_request_location', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
            } catch (DraftNoLongerEditable) {
                return $this->redirectToRoute('app_pickup_request_payment_return', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
            } catch (PaymentGatewayUnavailable) {
                $form->addError($this->validatorError('pickup_request.payment_gateway_unavailable'));
            }
        }

        return $this->render('pickup_request/items.html.twig', ['pickup_request' => $pickupRequest, 'form' => $form], $this->formResponse($form));
    }

    #[Route('/{id}/location', name: 'app_pickup_request_location', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PickupRequestVoter::EDIT_DRAFT, subject: 'pickupRequest')]
    public function location(Request $request, PickupRequest $pickupRequest): Response
    {
        $form = $this->createForm(PickupLocationType::class, $pickupRequest->isLocated() ? LocationData::fromRequest($pickupRequest) : LocationData::blank())->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var LocationData $data */
            $data = $form->getData();
            try {
                $this->draftEditor->updateLocation($pickupRequest, $data);

                return $this->redirectToRoute('app_pickup_request_summary', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
            } catch (AddressNotFound) {
                $form->get('street')->addError($this->validatorError('pickup_location.address.not_found'));
            } catch (GeocodingUnavailable) {
                $form->get('street')->addError($this->validatorError('pickup_location.address.geocoding_unavailable'));
            } catch (DraftNoLongerEditable) {
                return $this->redirectToRoute('app_pickup_request_payment_return', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
            } catch (PaymentGatewayUnavailable) {
                $form->addError($this->validatorError('pickup_request.payment_gateway_unavailable'));
            }
        }

        return $this->render('pickup_request/location.html.twig', ['pickup_request' => $pickupRequest, 'form' => $form], $this->formResponse($form));
    }

    #[Route('/{id}/summary', name: 'app_pickup_request_summary', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PickupRequestVoter::EDIT_DRAFT, subject: 'pickupRequest')]
    public function summary(PickupRequest $pickupRequest): Response
    {
        if (PickupRequestDraftEditor::STEP_SUMMARY !== $this->draftEditor->currentStep($pickupRequest)) {
            return $this->redirectToRoute('app_pickup_request_location', ['id' => $pickupRequest->getId()]);
        }

        return $this->renderSummary($pickupRequest, $this->createForm(CheckoutType::class, new CheckoutData()));
    }

    #[Route('/{id}/checkout', name: 'app_pickup_request_checkout', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(PickupRequestVoter::PAY, subject: 'pickupRequest')]
    public function checkout(
        Request $request,
        PickupRequest $pickupRequest,
        CheckoutStarter $checkoutStarter,
        RateLimiterFactoryInterface $pickupCheckoutLimiter,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(CheckoutType::class, new CheckoutData())->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderSummary($pickupRequest, $form, status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$pickupCheckoutLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            $this->addFlash('error', 'flash.too_many_attempts');

            return $this->renderSummary($pickupRequest, $form, status: Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $session = $checkoutStarter->start($pickupRequest, $user);
        } catch (CheckoutRefused $refusal) {
            $message = $this->translator->trans($refusal->getTranslationKey(), $refusal->getTranslationParameters());

            return $this->renderSummary($pickupRequest, $form, $message, Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (PaymentGatewayUnavailable) {
            return $this->renderSummary($pickupRequest, $form, $this->translator->trans('checkout.refused.gateway_unavailable'), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->redirect($session->url, Response::HTTP_SEE_OTHER);
    }

    /**
     * Read-only: the browser coming back changes nothing (payments-stripe.md rule 2).
     */
    #[Route('/{id}/payment/return', name: 'app_pickup_request_payment_return', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PickupRequestVoter::VIEW, subject: 'pickupRequest')]
    public function paymentReturn(PickupRequest $pickupRequest): Response
    {
        return $this->render('pickup_request/payment_return.html.twig', ['pickup_request' => $pickupRequest]);
    }

    #[Route('/{id}/payment/cancel', name: 'app_pickup_request_payment_cancel', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PickupRequestVoter::EDIT_DRAFT, subject: 'pickupRequest')]
    public function paymentCancel(PickupRequest $pickupRequest): Response
    {
        $this->addFlash('info', 'flash.payment.abandoned');

        return $this->redirectToRoute('app_pickup_request_summary', ['id' => $pickupRequest->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderSummary(PickupRequest $pickupRequest, FormInterface $form, ?string $refusal = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('pickup_request/summary.html.twig', [
            'pickup_request' => $pickupRequest,
            'form' => $form,
            'refusal' => $refusal,
        ], new Response(status: $status));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function formResponse(FormInterface $form): Response
    {
        return new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    private function validatorError(string $key): FormError
    {
        return new FormError($this->translator->trans($key, [], 'validators'));
    }
}
