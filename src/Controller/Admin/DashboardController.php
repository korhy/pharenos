<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Entry of the administration. The dashboard is post-V1: for now it leads to the first referential.
 */
#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'app_admin', methods: ['GET'])]
    public function index(): RedirectResponse
    {
        return $this->redirectToRoute('app_admin_device_category_index');
    }
}
