<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\Coherence\CoherenceCheckResult;
use App\DTO\TranslatableKey;
use App\Entity\CoherenceTolerance;
use App\Entity\FicheMatiere;
use App\Entity\Parcours;
use App\Entity\User;
use App\Service\Coherence\CoherenceAnalyzerService;
use App\Utils\TurboStreamResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/coherence', name: 'app_coherence_')]
#[IsGranted('ROLE_ADMIN')]
class CoherenceController extends BaseController
{
    public function __construct(
        private readonly CoherenceAnalyzerService   $coherenceAnalyzer,
        private readonly TurboStreamResponseFactory $turboStream,
    )
    {
    }

    #[Route('/parcours/{parcours}', name: 'parcours_modal', requirements: ['parcours' => '\d+'], methods: ['GET'])]
    public function parcoursModal(Request $request, Parcours $parcours): Response
    {
        $inlineFrameId = $this->resolveInlineFrameId($request);
        $result = $this->coherenceAnalyzer->getIndicatorForParcours($parcours);
        $context = $this->buildParcoursModalContext($parcours, $result, $inlineFrameId);

        if ($inlineFrameId !== null) {
            return $this->render('coherence/_frame.html.twig', array_merge($context, [
                'frameId' => $inlineFrameId,
            ]));
        }

        if ($this->isTurboOrAjax($request)) {
            return $this->turboStream->streamOpenModalFromTemplates(
                new TranslatableKey('coherence.parcours.modal_title', ['%libelle%' => (string)$parcours->getDisplay()], 'modal'),
                new TranslatableKey('coherence.parcours.modal_subtitle', ['%formation%' => (string)($parcours->getFormation()?->getDisplay() ?? '')], 'modal'),
                'coherence/_modal.html.twig',
                $context,
                'coherence/_modal_footer.html.twig',
                $context
            );
        }

        return $this->render('coherence/show.html.twig', array_merge($context, [
            'title' => sprintf('Cohérence — %s', $parcours->getDisplay()),
        ]));
    }

    #[Route('/parcours/{parcours}/analyser', name: 'parcours_analyze', requirements: ['parcours' => '\d+'], methods: ['POST'])]
    public function analyzeParcours(Request $request, Parcours $parcours): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_analyze_parcours_' . $parcours->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        $useAi = $request->request->getBoolean('use_ai', true);
        $force = $request->request->getBoolean('force', true);

        $result = $this->coherenceAnalyzer->analyzeParcours(
            $parcours,
            useAi: $useAi,
            forceRefresh: $force,
            persist: true
        );

        if ($this->isTurboOrAjax($request)) {
            $context = $this->buildParcoursModalContext($parcours, $result, $inlineFrameId);

            if ($inlineFrameId !== null) {
                $contentStream = $this->renderView('coherence/_frame_stream.html.twig', array_merge($context, [
                    'frameId' => $inlineFrameId,
                ]));
            } else {
                $contentStream = $this->turboStream->renderModalStreams(
                    new TranslatableKey('coherence.parcours.modal_title', ['%libelle%' => (string)$parcours->getDisplay()], 'modal'),
                    new TranslatableKey('coherence.parcours.modal_subtitle', ['%formation%' => (string)($parcours->getFormation()?->getDisplay() ?? '')], 'modal'),
                    'coherence/_modal.html.twig',
                    $context,
                    'coherence/_modal_footer.html.twig',
                    $context
                );
            }

            $badgeStream = $this->renderView('coherence/_badge_stream.html.twig', [
                'targets' => '.js-coherence-badge-parcours-' . $parcours->getId(),
                'parcours' => $parcours,
                'ficheMatiere' => null,
                'result' => $result,
            ]);

            $toastMessage = $result->fallbackReason !== null
                ? 'Analyse déterministe enregistrée (IA indisponible : ' . $result->fallbackReason . ').'
                : ($result->isAiGenerated
                    ? sprintf('Analyse IA terminée : score %d/100.', $result->score)
                    : sprintf('Pré-filtre déterministe enregistré : score %d/100.', $result->score));

            $toastStream = $this->turboStream->renderToastStream(
                $toastMessage,
                $result->fallbackReason !== null ? 'warning' : 'success',
                false
            );

            return $this->turboStream->appendStreams($contentStream, $badgeStream, $toastStream);
        }

        $this->addFlash('success', sprintf('Analyse de cohérence mise à jour (%d/100).', $result->score));

        return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
    }

    #[Route('/parcours/{parcours}/tolerer', name: 'parcours_tolerate', requirements: ['parcours' => '\d+'], methods: ['POST'])]
    public function tolerateParcours(Request $request, Parcours $parcours): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_tolerate_parcours_' . $parcours->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        $scope = (string)$request->request->get('scope', CoherenceTolerance::SCOPE_ISSUE);
        $field = $this->nullableTrimmed($request->request->get('field'));
        $fieldLabel = $this->nullableTrimmed($request->request->get('field_label'));
        $category = $this->nullableTrimmed($request->request->get('category'));
        $originalMessage = $this->nullableTrimmed($request->request->get('original_message'));
        $reason = $this->resolveToleranceReason($request);
        $user = $this->getUser();

        $result = $this->coherenceAnalyzer->addParcoursTolerance(
            parcours: $parcours,
            scope: $scope,
            field: $field,
            fieldLabel: $fieldLabel,
            category: $category,
            originalMessage: $originalMessage,
            reason: $reason,
            user: $user instanceof User ? $user : null,
        );

        $toastMessage = $scope === CoherenceTolerance::SCOPE_ENTITY
            ? 'Parcours accepté en l\'état (sera réévalué automatiquement en cas de modification).'
            : 'Tolérance enregistrée sur ce point (sera invalidée si le champ est modifié).';

        if ($this->isTurboOrAjax($request)) {
            return $this->buildParcoursStreamResponse($parcours, $result, $inlineFrameId, $toastMessage, 'success');
        }

        $this->addFlash('success', $toastMessage);

        return $this->redirectToRoute('app_coherence_parcours_modal', ['parcours' => $parcours->getId()]);
    }

    #[Route('/parcours/{parcours}/tolerance/{tolerance}/revoquer', name: 'parcours_revoke_tolerance', requirements: ['parcours' => '\d+', 'tolerance' => '\d+'], methods: ['POST'])]
    public function revokeParcoursTolerance(Request $request, Parcours $parcours, CoherenceTolerance $tolerance): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_revoke_parcours_' . $parcours->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        try {
            $result = $this->coherenceAnalyzer->revokeParcoursTolerance($parcours, $tolerance);
        } catch (\InvalidArgumentException $e) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError($e->getMessage());
            }

            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_coherence_parcours_modal', ['parcours' => $parcours->getId()]);
        }

        $toastMessage = 'Tolérance retirée : le contrôle est de nouveau actif.';

        if ($this->isTurboOrAjax($request)) {
            return $this->buildParcoursStreamResponse($parcours, $result, $inlineFrameId, $toastMessage, 'info');
        }

        $this->addFlash('info', $toastMessage);

        return $this->redirectToRoute('app_coherence_parcours_modal', ['parcours' => $parcours->getId()]);
    }

    #[Route('/fiche-matiere/{ficheMatiere}', name: 'fiche_modal', requirements: ['ficheMatiere' => '\d+'], methods: ['GET'])]
    public function ficheModal(Request $request, FicheMatiere $ficheMatiere): Response
    {
        $inlineFrameId = $this->resolveInlineFrameId($request);
        $result = $this->coherenceAnalyzer->getIndicatorForFicheMatiere($ficheMatiere);
        $context = $this->buildFicheModalContext($ficheMatiere, $result, $inlineFrameId);

        if ($inlineFrameId !== null) {
            return $this->render('coherence/_frame.html.twig', array_merge($context, [
                'frameId' => $inlineFrameId,
            ]));
        }

        if ($this->isTurboOrAjax($request)) {
            return $this->turboStream->streamOpenModalFromTemplates(
                new TranslatableKey('coherence.fiche.modal_title', ['%libelle%' => (string)$ficheMatiere->getLibelle()], 'modal'),
                new TranslatableKey('coherence.fiche.modal_subtitle', ['%parcours%' => (string)($ficheMatiere->getParcours()?->getDisplay() ?? 'Hors diplôme')], 'modal'),
                'coherence/_modal.html.twig',
                $context,
                'coherence/_modal_footer.html.twig',
                $context
            );
        }

        return $this->render('coherence/show.html.twig', array_merge($context, [
            'title' => sprintf('Cohérence — %s', $ficheMatiere->getLibelle()),
        ]));
    }

    #[Route('/fiche-matiere/{ficheMatiere}/analyser', name: 'fiche_analyze', requirements: ['ficheMatiere' => '\d+'], methods: ['POST'])]
    public function analyzeFiche(Request $request, FicheMatiere $ficheMatiere): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_analyze_fiche_' . $ficheMatiere->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('fiche_matiere_v2_voir', ['slug' => $ficheMatiere->getSlug()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        $useAi = $request->request->getBoolean('use_ai', true);
        $force = $request->request->getBoolean('force', true);

        $result = $this->coherenceAnalyzer->analyzeFicheMatiere(
            $ficheMatiere,
            useAi: $useAi,
            forceRefresh: $force,
            persist: true
        );

        if ($this->isTurboOrAjax($request)) {
            $context = $this->buildFicheModalContext($ficheMatiere, $result, $inlineFrameId);

            if ($inlineFrameId !== null) {
                $contentStream = $this->renderView('coherence/_frame_stream.html.twig', array_merge($context, [
                    'frameId' => $inlineFrameId,
                ]));
            } else {
                $contentStream = $this->turboStream->renderModalStreams(
                    new TranslatableKey('coherence.fiche.modal_title', ['%libelle%' => (string)$ficheMatiere->getLibelle()], 'modal'),
                    new TranslatableKey('coherence.fiche.modal_subtitle', ['%parcours%' => (string)($ficheMatiere->getParcours()?->getDisplay() ?? 'Hors diplôme')], 'modal'),
                    'coherence/_modal.html.twig',
                    $context,
                    'coherence/_modal_footer.html.twig',
                    $context
                );
            }

            $badgeStream = $this->renderView('coherence/_badge_stream.html.twig', [
                'targets' => '.js-coherence-badge-fiche-' . $ficheMatiere->getId(),
                'parcours' => null,
                'ficheMatiere' => $ficheMatiere,
                'result' => $result,
            ]);

            $toastMessage = $result->fallbackReason !== null
                ? 'Analyse déterministe enregistrée (IA indisponible : ' . $result->fallbackReason . ').'
                : ($result->isAiGenerated
                    ? sprintf('Analyse IA terminée : score %d/100.', $result->score)
                    : sprintf('Pré-filtre déterministe enregistré : score %d/100.', $result->score));

            $toastStream = $this->turboStream->renderToastStream(
                $toastMessage,
                $result->fallbackReason !== null ? 'warning' : 'success',
                false
            );

            return $this->turboStream->appendStreams($contentStream, $badgeStream, $toastStream);
        }

        $this->addFlash('success', sprintf('Analyse de cohérence mise à jour (%d/100).', $result->score));

        return $this->redirectToRoute('fiche_matiere_v2_voir', ['slug' => $ficheMatiere->getSlug()]);
    }

    #[Route('/fiche-matiere/{ficheMatiere}/tolerer', name: 'fiche_tolerate', requirements: ['ficheMatiere' => '\d+'], methods: ['POST'])]
    public function tolerateFiche(Request $request, FicheMatiere $ficheMatiere): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_tolerate_fiche_' . $ficheMatiere->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('fiche_matiere_v2_voir', ['slug' => $ficheMatiere->getSlug()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        $scope = (string)$request->request->get('scope', CoherenceTolerance::SCOPE_ISSUE);
        $field = $this->nullableTrimmed($request->request->get('field'));
        $fieldLabel = $this->nullableTrimmed($request->request->get('field_label'));
        $category = $this->nullableTrimmed($request->request->get('category'));
        $originalMessage = $this->nullableTrimmed($request->request->get('original_message'));
        $reason = $this->resolveToleranceReason($request);
        $user = $this->getUser();

        $result = $this->coherenceAnalyzer->addFicheMatiereTolerance(
            fiche: $ficheMatiere,
            scope: $scope,
            field: $field,
            fieldLabel: $fieldLabel,
            category: $category,
            originalMessage: $originalMessage,
            reason: $reason,
            user: $user instanceof User ? $user : null,
        );

        $toastMessage = $scope === CoherenceTolerance::SCOPE_ENTITY
            ? 'Fiche matière acceptée en l\'état (sera réévaluée automatiquement en cas de modification).'
            : 'Tolérance enregistrée sur ce point (sera invalidée si le champ est modifié).';

        if ($this->isTurboOrAjax($request)) {
            return $this->buildFicheStreamResponse($ficheMatiere, $result, $inlineFrameId, $toastMessage, 'success');
        }

        $this->addFlash('success', $toastMessage);

        return $this->redirectToRoute('app_coherence_fiche_modal', ['ficheMatiere' => $ficheMatiere->getId()]);
    }

    #[Route('/fiche-matiere/{ficheMatiere}/tolerance/{tolerance}/revoquer', name: 'fiche_revoke_tolerance', requirements: ['ficheMatiere' => '\d+', 'tolerance' => '\d+'], methods: ['POST'])]
    public function revokeFicheTolerance(Request $request, FicheMatiere $ficheMatiere, CoherenceTolerance $tolerance): Response
    {
        $token = (string)$request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('coherence_revoke_fiche_' . $ficheMatiere->getId(), $token)) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError('Jeton de sécurité invalide. Veuillez recharger la page.');
            }

            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('fiche_matiere_v2_voir', ['slug' => $ficheMatiere->getSlug()]);
        }

        $inlineFrameId = $this->resolveInlineFrameId($request);
        try {
            $result = $this->coherenceAnalyzer->revokeFicheMatiereTolerance($ficheMatiere, $tolerance);
        } catch (\InvalidArgumentException $e) {
            if ($this->isTurboOrAjax($request)) {
                return $this->turboStream->streamToastError($e->getMessage());
            }

            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_coherence_fiche_modal', ['ficheMatiere' => $ficheMatiere->getId()]);
        }

        $toastMessage = 'Tolérance retirée : le contrôle est de nouveau actif.';

        if ($this->isTurboOrAjax($request)) {
            return $this->buildFicheStreamResponse($ficheMatiere, $result, $inlineFrameId, $toastMessage, 'info');
        }

        $this->addFlash('info', $toastMessage);

        return $this->redirectToRoute('app_coherence_fiche_modal', ['ficheMatiere' => $ficheMatiere->getId()]);
    }

    private function buildParcoursStreamResponse(
        Parcours             $parcours,
        CoherenceCheckResult $result,
        ?string              $inlineFrameId,
        string               $toastMessage,
        string               $toastType,
    ): Response
    {
        $context = $this->buildParcoursModalContext($parcours, $result, $inlineFrameId);

        if ($inlineFrameId !== null) {
            $contentStream = $this->renderView('coherence/_frame_stream.html.twig', array_merge($context, [
                'frameId' => $inlineFrameId,
            ]));
        } else {
            $contentStream = $this->turboStream->renderModalStreams(
                new TranslatableKey('coherence.parcours.modal_title', ['%libelle%' => (string)$parcours->getDisplay()], 'modal'),
                new TranslatableKey('coherence.parcours.modal_subtitle', ['%formation%' => (string)($parcours->getFormation()?->getDisplay() ?? '')], 'modal'),
                'coherence/_modal.html.twig',
                $context,
                'coherence/_modal_footer.html.twig',
                $context
            );
        }

        $badgeStream = $this->renderView('coherence/_badge_stream.html.twig', [
            'targets' => '.js-coherence-badge-parcours-' . $parcours->getId(),
            'parcours' => $parcours,
            'ficheMatiere' => null,
            'result' => $result,
        ]);

        $toastStream = $this->turboStream->renderToastStream($toastMessage, $toastType, false);

        return $this->turboStream->appendStreams($contentStream, $badgeStream, $toastStream);
    }

    private function buildFicheStreamResponse(
        FicheMatiere         $ficheMatiere,
        CoherenceCheckResult $result,
        ?string              $inlineFrameId,
        string               $toastMessage,
        string               $toastType,
    ): Response
    {
        $context = $this->buildFicheModalContext($ficheMatiere, $result, $inlineFrameId);

        if ($inlineFrameId !== null) {
            $contentStream = $this->renderView('coherence/_frame_stream.html.twig', array_merge($context, [
                'frameId' => $inlineFrameId,
            ]));
        } else {
            $contentStream = $this->turboStream->renderModalStreams(
                new TranslatableKey('coherence.fiche.modal_title', ['%libelle%' => (string)$ficheMatiere->getLibelle()], 'modal'),
                new TranslatableKey('coherence.fiche.modal_subtitle', ['%parcours%' => (string)($ficheMatiere->getParcours()?->getDisplay() ?? 'Hors diplôme')], 'modal'),
                'coherence/_modal.html.twig',
                $context,
                'coherence/_modal_footer.html.twig',
                $context
            );
        }

        $badgeStream = $this->renderView('coherence/_badge_stream.html.twig', [
            'targets' => '.js-coherence-badge-fiche-' . $ficheMatiere->getId(),
            'parcours' => null,
            'ficheMatiere' => $ficheMatiere,
            'result' => $result,
        ]);

        $toastStream = $this->turboStream->renderToastStream($toastMessage, $toastType, false);

        return $this->turboStream->appendStreams($contentStream, $badgeStream, $toastStream);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildParcoursModalContext(Parcours $parcours, CoherenceCheckResult $result, ?string $inlineFrameId = null): array
    {
        $canEdit = $this->isGranted('EDIT', $parcours);

        return [
            'entityType' => 'parcours',
            'parcours' => $parcours,
            'ficheMatiere' => null,
            'result' => $result,
            'aiConfigured' => $this->coherenceAnalyzer->isAiConfigured(),
            'analyzeRoute' => $this->generateUrl('app_coherence_parcours_analyze', ['parcours' => $parcours->getId()]),
            'csrfTokenId' => 'coherence_analyze_parcours_' . $parcours->getId(),
            'tolerateRoute' => $this->generateUrl('app_coherence_parcours_tolerate', ['parcours' => $parcours->getId()]),
            'tolerateCsrfTokenId' => 'coherence_tolerate_parcours_' . $parcours->getId(),
            'revokeRouteName' => 'app_coherence_parcours_revoke_tolerance',
            'revokeRouteEntityParam' => 'parcours',
            'revokeRouteEntityId' => $parcours->getId(),
            'revokeCsrfTokenId' => 'coherence_revoke_parcours_' . $parcours->getId(),
            'defaultReasons' => CoherenceTolerance::DEFAULT_REASONS,
            'editUrl' => $canEdit ? $this->generateUrl('parcours_v2_modifier', ['parcours' => $parcours->getId()]) : null,
            'viewUrl' => $this->generateUrl('parcours_v2_voir', ['parcours' => $parcours->getId()]),
            'inlineFrameId' => $inlineFrameId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFicheModalContext(FicheMatiere $ficheMatiere, CoherenceCheckResult $result, ?string $inlineFrameId = null): array
    {
        $canEdit = $this->isGranted('EDIT', $ficheMatiere);

        return [
            'entityType' => 'fiche_matiere',
            'parcours' => null,
            'ficheMatiere' => $ficheMatiere,
            'result' => $result,
            'aiConfigured' => $this->coherenceAnalyzer->isAiConfigured(),
            'analyzeRoute' => $this->generateUrl('app_coherence_fiche_analyze', ['ficheMatiere' => $ficheMatiere->getId()]),
            'csrfTokenId' => 'coherence_analyze_fiche_' . $ficheMatiere->getId(),
            'tolerateRoute' => $this->generateUrl('app_coherence_fiche_tolerate', ['ficheMatiere' => $ficheMatiere->getId()]),
            'tolerateCsrfTokenId' => 'coherence_tolerate_fiche_' . $ficheMatiere->getId(),
            'revokeRouteName' => 'app_coherence_fiche_revoke_tolerance',
            'revokeRouteEntityParam' => 'ficheMatiere',
            'revokeRouteEntityId' => $ficheMatiere->getId(),
            'revokeCsrfTokenId' => 'coherence_revoke_fiche_' . $ficheMatiere->getId(),
            'defaultReasons' => CoherenceTolerance::DEFAULT_REASONS,
            'editUrl' => $canEdit ? $this->generateUrl('fiche_matiere_v2_modifier', ['id' => $ficheMatiere->getId()]) : null,
            'viewUrl' => $this->generateUrl('fiche_matiere_v2_voir', ['slug' => $ficheMatiere->getSlug()]),
            'inlineFrameId' => $inlineFrameId,
        ];
    }

    private function resolveToleranceReason(Request $request): ?string
    {
        $preset = $this->nullableTrimmed($request->request->get('reason_preset'));
        $custom = $this->nullableTrimmed($request->request->get('reason_custom'));

        if ($preset !== null && $custom !== null) {
            return $preset . ' — ' . $custom;
        }

        return $custom ?? $preset;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolveInlineFrameId(Request $request): ?string
    {
        $candidate = $request->query->get('frame')
            ?? $request->request->get('frame')
            ?? $request->headers->get('Turbo-Frame');

        if (!is_string($candidate) || $candidate === '') {
            return null;
        }

        if (preg_match('/^coherence_[a-zA-Z0-9_-]{1,64}$/', $candidate) !== 1) {
            return null;
        }

        return $candidate;
    }

    private function isTurboOrAjax(Request $request): bool
    {
        return $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string)$request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->headers->get('Turbo-Frame') !== null
            || $request->isXmlHttpRequest();
    }
}
