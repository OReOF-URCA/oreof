<?php

declare(strict_types=1);

namespace App\Controller\Ai;

use App\Service\Ai\TextSummarizerService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class TextSummarizerController extends AbstractController
{
    public function __construct(
        private readonly TextSummarizerService $summarizer,
        private readonly ?LoggerInterface      $logger = null,
    )
    {
    }

    #[Route('/ia/resumer-texte', name: 'app_ai_summarize_text', methods: ['POST'])]
    public function summarize(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(['error' => 'Requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (!is_array($payload)) {
            return $this->json(['error' => 'Requête invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $csrfToken = (string)($payload['_token'] ?? '');
        if (!$this->isCsrfTokenValid('ai_summarize_text', $csrfToken)) {
            return $this->json(['error' => 'Jeton de sécurité invalide. Veuillez recharger la page.'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->summarizer->isConfigured()) {
            return $this->json([
                'error' => 'L\'assistant IA n\'est pas configuré sur cette instance.',
                'apiUnavailable' => true,
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $text = trim((string)($payload['text'] ?? ''));
        if ($text === '') {
            return $this->json(['error' => 'Veuillez saisir ou coller un texte à résumer.'], Response::HTTP_BAD_REQUEST);
        }

        $maxLength = (int)($payload['maxLength'] ?? 3000);
        $maxLength = max(50, min(20000, $maxLength));

        $isHtml = (bool)($payload['isHtml'] ?? false);
        $fieldLabel = isset($payload['fieldLabel']) ? mb_substr(trim((string)$payload['fieldLabel']), 0, 150) : null;
        $instructions = isset($payload['instructions']) ? mb_substr(trim((string)$payload['instructions']), 0, 500) : null;

        try {
            $result = $this->summarizer->summarize(
                sourceText: $text,
                maxLength: $maxLength,
                isHtml: $isHtml,
                fieldLabel: $fieldLabel !== '' ? $fieldLabel : null,
                instructions: $instructions !== '' ? $instructions : null,
            );

            return $this->json($result);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger?->error('Erreur lors du résumé IA : {message}', ['message' => $e->getMessage()]);

            return $this->json([
                'error' => 'Le service d\'IA est momentanément indisponible. Vous pouvez saisir ou ajuster votre texte manuellement.',
                'apiUnavailable' => true,
            ], Response::HTTP_BAD_GATEWAY);
        }
    }
}
