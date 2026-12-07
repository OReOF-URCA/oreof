<?php

declare(strict_types=1);

namespace App\Controller;

use App\Classes\AddUser;
use App\Service\User\InlineUserCreator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserInlineCreateController extends AbstractController
{
    #[Route('/utilisateur/inline-create', name: 'app_user_inline_create', methods: ['POST'])]
    public function __invoke(
        Request           $request,
        InlineUserCreator $inlineUserCreator,
        AddUser           $addUser,
    ): JsonResponse
    {
        $payload = [];
        $contentType = (string)$request->headers->get('Content-Type', '');
        if (str_contains($contentType, 'application/json')) {
            try {
                $decoded = json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            } catch (\JsonException) {
                return $this->json(['message' => 'Requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
            }
        } else {
            $payload = $request->request->all();
        }

        $token = (string)($payload['_token'] ?? $request->headers->get('X-CSRF-Token', ''));
        if (!$this->isCsrfTokenValid('inline_create_user', $token)) {
            return $this->json(['message' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        $email = trim((string)($payload['email'] ?? ''));
        if ($email === '' || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return $this->json([
                'message' => 'Veuillez saisir une adresse email valide.',
                'fieldErrors' => ['email' => 'Adresse email invalide.'],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $existing = $inlineUserCreator->findExistingByEmail($email);
        if ($existing !== null) {
            return $this->json([
                'id' => $existing->getId(),
                'display' => $existing->getDisplay(),
                'created' => false,
            ]);
        }

        if ($inlineUserCreator->isEstablishmentEmail($email)) {
            $user = $addUser->addUser($email);
            if ($user === null) {
                return $this->json([
                    'message' => sprintf('Aucun compte trouvé dans le LDAP pour l’email "%s".', $email),
                    'fieldErrors' => ['email' => sprintf('Aucun compte trouvé dans le LDAP pour "%s".', $email)],
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->json([
                'id' => $user->getId(),
                'display' => $user->getDisplay(),
                'created' => true,
            ]);
        }

        $fieldErrors = [];
        if (mb_strlen($email, 'UTF-8') > 180) {
            $fieldErrors['email'] = 'L\'adresse email ne doit pas dépasser 180 caractères.';
        }

        $nom = trim((string)($payload['nom'] ?? ''));
        $prenom = trim((string)($payload['prenom'] ?? ''));

        if ($nom === '') {
            $fieldErrors['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($nom, 'UTF-8') > 50) {
            $fieldErrors['nom'] = 'Le nom ne doit pas dépasser 50 caractères.';
        }

        if ($prenom === '') {
            $fieldErrors['prenom'] = 'Le prénom est obligatoire.';
        } elseif (mb_strlen($prenom, 'UTF-8') > 50) {
            $fieldErrors['prenom'] = 'Le prénom ne doit pas dépasser 50 caractères.';
        }

        if ($fieldErrors !== []) {
            return $this->json([
                'message' => implode(' ', array_values($fieldErrors)),
                'fieldErrors' => $fieldErrors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sendAccessEmail = filter_var($payload['sendAccessEmail'] ?? false, \FILTER_VALIDATE_BOOLEAN);
        $user = $inlineUserCreator->createExternalUser($email, $nom, $prenom, $sendAccessEmail);

        return $this->json([
            'id' => $user->getId(),
            'display' => $user->getDisplay(),
            'created' => true,
        ]);
    }
}
