<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Api\PersonalKeys;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PersonalKeyController extends AbstractController
{
    #[Route('/private/v1/key', name: 'app_pat_check', methods: ['GET'])]
    #[IsGranted('ROLE_KEY_CHECK')]
    public function check(): JsonResponse
    {
        return $this->json(['scope' => 'key:check', 'active' => true], 200, ['Cache-Control' => 'no-store']);
    }

    #[Route('/utilisateur/cles', name: 'app_pat_profile', methods: ['GET', 'POST'])]
    #[Route('/administration/cles', name: 'app_pat_admin', methods: ['GET', 'POST'])]
    public function index(Request $request, PersonalKeys $keys): Response
    {
        $route = $request->attributes->getString('_route');
        $admin = $route === 'app_pat_admin';
        if ($admin) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }
        $user = $this->getUser();
        if (!$user instanceof User || !PersonalKeys::active($user) || $this->isGranted('IS_IMPERSONATOR')) {
            throw $this->createAccessDeniedException();
        }
        $school = (int) $user->getEtablissement()?->getId();
        $owner = (int) $user->getId();
        $page = max(1, min(100000, $request->query->getInt('page', 1)));
        $secret = $error = null;
        if ($request->isMethod('POST')) {
            $form = $request->request;
            $action = $form->getString('action');
            $id = $form->getInt('id');
            if (!$this->isCsrfTokenValid($route.'-'.$action.'-'.$id, $form->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            if ($action === 'issue' && !$admin) {
                $secret = $keys->issue($school, $owner, trim($form->getString('label')), $form->getInt('days'));
                if ($secret === null) {
                    $error = 'Création impossible. Vérifiez le nom, la durée, l’activation et la limite de cinq clés actives.';
                }
            } elseif ($action === 'revoke' && $id > 0) {
                $keys->revoke($school, $owner, $id, $admin);
            } elseif ($admin && in_array($action, ['enable', 'disable'], true)) {
                $keys->configure($school, $action === 'enable');
            } else {
                throw $this->createAccessDeniedException();
            }
            if ($secret === null && $error === null) {
                return $this->redirectToRoute($route, [], 303);
            }
        }

        $response = $this->render('user/cles.html.twig', [
            'admin' => $admin, 'route' => $route, 'page' => $page, 'secret' => $secret, 'error' => $error,
            'enabled' => $keys->enabled($school), 'durations' => PersonalKeys::DAYS,
            'rows' => $keys->dashboard($school, $admin ? null : $owner, $page),
            'anonymous' => $admin ? $keys->anonymousFailures() : 0,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Turbo-Cache-Control', 'no-cache');

        return $response;
    }
}
