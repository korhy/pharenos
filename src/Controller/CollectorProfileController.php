<?php

declare(strict_types=1);

namespace App\Controller;

use App\Collector\CollectorProfileEditor;
use App\Collector\Exception\AlreadyApplied;
use App\Collector\Exception\ReviewNotAllowed;
use App\Collector\Exception\SiretAlreadyUsed;
use App\Dto\CollectorApplicationData;
use App\Dto\CollectorSettingsData;
use App\Entity\User;
use App\Form\CollectorApplicationType;
use App\Form\CollectorSettingsType;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Repository\CollectorProfileRepository;
use App\Security\Voter\CollectorProfileVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Devenir collecteur » and « Mon profil collecteur » (CDC §7.III.A and F). The profile is always
 * the one of the logged-in account: no identifier in the URLs.
 */
final class CollectorProfileController extends AbstractController
{
    public function __construct(
        private readonly CollectorProfileRepository $profiles,
        private readonly CollectorProfileEditor $editor,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/collector/apply', name: 'app_collector_apply', methods: ['GET', 'POST'])]
    public function apply(Request $request, #[CurrentUser] User $user): Response
    {
        if (null !== $this->profiles->findOneByUser($user)) {
            return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->isGranted(CollectorProfileVoter::APPLY, $user)) {
            return $this->render('collector/verify_email_required.html.twig', response: new Response(
                status: $request->isMethod('POST') ? Response::HTTP_FORBIDDEN : Response::HTTP_OK,
            ));
        }

        $data = new CollectorApplicationData();
        $form = $this->createForm(CollectorApplicationType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->editor->apply($user, $data);
                $this->addFlash('success', 'flash.collector.applied');

                return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
            } catch (AlreadyApplied) {
                return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
            } catch (SiretAlreadyUsed) {
                $form->get('siret')->addError(new FormError($this->translator->trans('collector_profile.siret.already_used', domain: 'validators')));
            } catch (AddressNotFound|GeocodingUnavailable $exception) {
                $this->addCityError($form, $exception);
            }
        }

        return $this->render('collector/apply.html.twig', ['form' => $form]);
    }

    #[Route('/collector/profile', name: 'app_collector_profile', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): Response
    {
        $profile = $this->profiles->findOneByUser($user);
        if (null === $profile) {
            return $this->redirectToRoute('app_collector_apply');
        }

        return $this->render('collector/profile.html.twig', ['profile' => $profile]);
    }

    #[Route('/collector/profile/edit', name: 'app_collector_profile_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user): Response
    {
        $profile = $this->profiles->findOneByUser($user);
        if (null === $profile) {
            return $this->redirectToRoute('app_collector_apply');
        }

        // A rejected profile is corrected as a new application.
        if ($this->isGranted(CollectorProfileVoter::RESUBMIT, $profile)) {
            return $this->redirectToRoute('app_collector_resubmit', status: Response::HTTP_SEE_OTHER);
        }

        $data = CollectorSettingsData::fromProfile($profile);
        $form = $this->createForm(CollectorSettingsType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->editor->update($profile, $data);
                $this->addFlash('success', 'flash.collector.updated');

                return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
            } catch (AddressNotFound|GeocodingUnavailable $exception) {
                $this->addCityError($form, $exception);
            }
        }

        return $this->render('collector/edit.html.twig', ['form' => $form]);
    }

    #[Route('/collector/profile/resubmit', name: 'app_collector_resubmit', methods: ['GET', 'POST'])]
    public function resubmit(Request $request, #[CurrentUser] User $user): Response
    {
        $profile = $this->profiles->findOneByUser($user);
        if (null === $profile) {
            return $this->redirectToRoute('app_collector_apply', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->isGranted(CollectorProfileVoter::RESUBMIT, $profile)) {
            return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
        }

        $data = CollectorApplicationData::fromProfile($profile);
        $form = $this->createForm(CollectorApplicationType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->editor->resubmit($profile, $data);
                $this->addFlash('success', 'flash.collector.resubmitted');

                return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
            } catch (ReviewNotAllowed) {
                return $this->redirectToRoute('app_collector_profile', status: Response::HTTP_SEE_OTHER);
            } catch (SiretAlreadyUsed) {
                $form->get('siret')->addError(new FormError($this->translator->trans('collector_profile.siret.already_used', domain: 'validators')));
            } catch (AddressNotFound|GeocodingUnavailable $exception) {
                $this->addCityError($form, $exception);
            }
        }

        return $this->render('collector/resubmit.html.twig', ['form' => $form]);
    }

    /** Public, outside `^/collector/`: it can be read before signing up. */
    #[Route('/collector-charter', name: 'app_collector_charter', methods: ['GET'])]
    public function charter(): Response
    {
        return $this->render('collector/charter.html.twig');
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function addCityError(FormInterface $form, AddressNotFound|GeocodingUnavailable $exception): void
    {
        $key = $exception instanceof AddressNotFound ? 'collector_profile.city.not_found' : 'collector_profile.city.geocoding_unavailable';
        $form->get('city')->addError(new FormError($this->translator->trans($key, [], 'validators')));
    }
}
