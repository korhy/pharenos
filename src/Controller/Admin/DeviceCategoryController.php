<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\DeviceCategoryFilter;
use App\Entity\DeviceCategory;
use App\Form\Admin\DeviceCategoryType;
use App\Form\Filter\DeviceCategoryFilterType;
use App\Repository\DeviceCategoryRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/categories')]
#[IsGranted('ROLE_ADMIN')]
final class DeviceCategoryController extends AbstractController
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly DeviceCategoryRepository $repository,
    ) {
    }

    #[Route('', name: 'app_admin_device_category_index', methods: ['GET'])]
    public function index(Request $request, PaginatorInterface $paginator): Response
    {
        $filter = new DeviceCategoryFilter();
        $filterForm = $this->createForm(DeviceCategoryFilterType::class, $filter)->handleRequest($request);

        return $this->render('admin/device_category/index.html.twig', [
            'filter_form' => $filterForm->createView(),
            'pagination' => $paginator->paginate(
                $this->repository->createListQueryBuilder($filter),
                max(1, $request->query->getInt('page', 1)),
                self::PER_PAGE,
            ),
        ]);
    }

    #[Route('/new', name: 'app_admin_device_category_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new DeviceCategory(), 'admin/device_category/new.html.twig', 'flash.device_category.created');
    }

    #[Route('/{id}/edit', name: 'app_admin_device_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, DeviceCategory $category): Response
    {
        return $this->handleForm($request, $category, 'admin/device_category/edit.html.twig', 'flash.device_category.updated');
    }

    private function handleForm(Request $request, DeviceCategory $category, string $template, string $flash): Response
    {
        $form = $this->createForm(DeviceCategoryType::class, $category)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->repository->save($category);
            $this->addFlash('success', $flash);

            return $this->redirectToRoute('app_admin_device_category_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render($template, ['category' => $category, 'form' => $form], new Response(
            status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        ));
    }
}
