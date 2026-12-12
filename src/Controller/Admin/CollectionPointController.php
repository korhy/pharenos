<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\CollectionPointFilter;
use App\Entity\CollectionPoint;
use App\Form\Admin\CollectionPointType;
use App\Form\Filter\CollectionPointFilterType;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Repository\CollectionPointRepository;
use App\Service\CollectionPointEditor;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/collection-points')]
#[IsGranted('ROLE_ADMIN')]
final class CollectionPointController extends AbstractController
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly CollectionPointRepository $repository,
        private readonly CollectionPointEditor $editor,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_admin_collection_point_index', methods: ['GET'])]
    public function index(Request $request, PaginatorInterface $paginator): Response
    {
        $filter = new CollectionPointFilter();
        $filterForm = $this->createForm(CollectionPointFilterType::class, $filter)->handleRequest($request);

        return $this->render('admin/collection_point/index.html.twig', [
            'filter_form' => $filterForm->createView(),
            'pagination' => $paginator->paginate(
                $this->repository->createListQueryBuilder($filter),
                max(1, $request->query->getInt('page', 1)),
                self::PER_PAGE,
            ),
        ]);
    }

    #[Route('/new', name: 'app_admin_collection_point_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new CollectionPoint(), 'admin/collection_point/new.html.twig', 'flash.collection_point.created');
    }

    #[Route('/{id}/edit', name: 'app_admin_collection_point_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, CollectionPoint $point): Response
    {
        return $this->handleForm($request, $point, 'admin/collection_point/edit.html.twig', 'flash.collection_point.updated');
    }

    private function handleForm(Request $request, CollectionPoint $point, string $template, string $flash): Response
    {
        $form = $this->createForm(CollectionPointType::class, $point)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->editor->save($point);
                $this->addFlash('success', $flash);

                return $this->redirectToRoute('app_admin_collection_point_index', status: Response::HTTP_SEE_OTHER);
            } catch (AddressNotFound) {
                $form->get('street')->addError($this->addressError('collection_point.address.not_found'));
            } catch (GeocodingUnavailable) {
                $form->get('street')->addError($this->addressError('collection_point.address.geocoding_unavailable'));
            }
        }

        return $this->render($template, ['point' => $point, 'form' => $form], new Response(
            status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        ));
    }

    private function addressError(string $key): FormError
    {
        return new FormError($this->translator->trans($key, [], 'validators'));
    }
}
