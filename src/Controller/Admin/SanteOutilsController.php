<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\Dev\SystemHealthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/administration/sante-outils', name: 'app_admin_sante_outils_')]
final class SanteOutilsController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(SystemHealthService $healthService): Response
    {
        return $this->render('admin/sante_outils/index.html.twig', [
            'diagnostics' => $healthService->collectDiagnostics(),
        ]);
    }

    #[Route('/gotenberg/restart', name: 'restart_gotenberg', methods: ['POST'])]
    public function restartGotenberg(Request $request, SystemHealthService $healthService): Response
    {
        $token = (string)$request->request->get('_token');
        if (!$this->isCsrfTokenValid('sante_outils_restart_gotenberg', $token)) {
            $this->addFlash('danger', 'Jeton CSRF invalide pour la relance de Gotenberg.');

            return $this->redirectToRoute('app_admin_sante_outils_index');
        }

        $result = $healthService->restartGotenberg();
        $this->addFlash(
            $result['success'] ? 'success' : 'warning',
            $result['message'] . ($result['output'] !== null ? ' — ' . $result['output'] : '')
        );

        return $this->redirectToRoute('app_admin_sante_outils_index');
    }
}
