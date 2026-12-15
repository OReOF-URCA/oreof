<?php

declare(strict_types=1);

namespace App\Workflow\Bulk;

use App\Entity\ChangeRf;
use App\Entity\DpeParcours;
use App\Entity\FicheMatiere;
use App\Entity\User;
use App\Events\HistoriqueFicheMatiereEvent;
use App\Events\HistoriqueParcoursEvent;
use App\Repository\ChangeRfRepository;
use App\Repository\DpeParcoursRepository;
use App\Repository\FicheMatiereRepository;
use App\Service\CampagneAccessibilityService;
use App\Service\Offre\RemplissageSuspension;
use App\Service\SecureUploadService;
use Dannebicque\WorkflowOperationsBundle\Exception\OperationNotExecutableException;
use Dannebicque\WorkflowOperationsBundle\Model\OperationStatus;
use Dannebicque\WorkflowOperationsBundle\Operation\OperationContextNormalizer;
use Dannebicque\WorkflowOperationsBundle\Operation\WorkflowOperationExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class BulkWorkflowManager
{
    public const DPE_PARCOURS = 'dpeParcours';
    public const DPE_PARCOURS_PUBLICATION = 'dpeParcoursPublication';
    public const FICHE = 'fiche';
    public const CHANGE_RF = 'changeRf';

    public function __construct(
        private DpeParcoursRepository $dpeParcoursRepository,
        private FicheMatiereRepository $ficheMatiereRepository,
        private ChangeRfRepository $changeRfRepository,
        private WorkflowOperationExecutor $operationExecutor,
        private OperationContextNormalizer $contextNormalizer,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private SecureUploadService $secureUploadService,
        private CampagneAccessibilityService $campagneAccessibilityService,
        #[Target('dpeParcours')]
        private WorkflowInterface $dpeParcoursWorkflow,
        #[Target('dpeParcoursPublication')]
        private WorkflowInterface            $dpeParcoursPublicationWorkflow,
        #[Target('fiche')]
        private WorkflowInterface $ficheWorkflow,
        #[Target('changeRf')]
        private WorkflowInterface $changeRfWorkflow,
    ) {
    }

    public function supports(string $workflowName): bool
    {
        return in_array($workflowName, [self::DPE_PARCOURS, self::DPE_PARCOURS_PUBLICATION, self::FICHE, self::CHANGE_RF], true);
    }

    public function label(string $workflowName, int $count = 1): string
    {
        return match ($workflowName) {
            self::DPE_PARCOURS => 'parcours',
            self::DPE_PARCOURS_PUBLICATION => $count > 1 ? 'publications de parcours' : 'publication de parcours',
            self::FICHE => $count > 1 ? 'fiches matières' : 'fiche matière',
            self::CHANGE_RF => $count > 1 ? 'demandes de changement de responsable' : 'demande de changement de responsable',
            default => throw new \InvalidArgumentException('Workflow non pris en charge.'),
        };
    }

    /** @return array<string, mixed> */
    public function transitionMetadata(string $workflowName, string $transitionName): array
    {
        $workflow = $this->workflow($workflowName);

        foreach ($workflow->getDefinition()->getTransitions() as $transition) {
            if ($transitionName === $transition->getName()) {
                return $workflow->getMetadataStore()->getTransitionMetadata($transition);
            }
        }

        throw new \InvalidArgumentException(sprintf(
            'La transition "%s" n’existe pas dans le workflow "%s".',
            $transitionName,
            $workflowName,
        ));
    }

    /** @return array<string, mixed> */
    public function formOptions(string $workflowName, string $transitionName, array $metadata): array
    {
        if (self::CHANGE_RF !== $workflowName) {
            return [];
        }

        return [
            'meta' => $metadata,
            'transition' => $transitionName,
        ];
    }

    /**
     * @param list<int> $ids
     */
    public function getTimelineBlockingReason(string $workflowName, string $transitionName, array $ids): ?string
    {
        if (self::DPE_PARCOURS !== $workflowName) {
            return null;
        }

        $metadata = $this->transitionMetadata($workflowName, $transitionName);
        $firstSubject = null;

        foreach ($ids as $id) {
            $subject = $this->dpeParcoursRepository->find($id);
            if (!$subject instanceof DpeParcours) {
                continue;
            }

            $firstSubject ??= $subject;
            if ($this->campagneAccessibilityService->canExecuteTransition(
                $transitionName,
                $metadata,
                $subject->getCampagneCollecte(),
            )) {
                return null;
            }
        }

        if ($firstSubject instanceof DpeParcours) {
            return $this->campagneAccessibilityService->getTransitionDisabledReason(
                $transitionName,
                $metadata,
                $firstSubject->getCampagneCollecte(),
            ) ?? 'Cette action n’est pas autorisée dans la période actuelle.';
        }

        if (!$this->campagneAccessibilityService->canExecuteTransition($transitionName, $metadata)) {
            return $this->campagneAccessibilityService->getTransitionDisabledReason($transitionName, $metadata)
                ?? 'Cette action n’est pas autorisée dans la période actuelle.';
        }

        return null;
    }

    /**
     * @param list<int> $ids
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $preloadedRuntime
     */
    public function execute(
        string $workflowName,
        string $transitionName,
        array $ids,
        array $formData,
        UserInterface $actor,
        Request $request,
        array $preloadedRuntime = [],
    ): BulkWorkflowResult {
        $workflow = $this->workflow($workflowName);
        $metadata = $this->transitionMetadata($workflowName, $transitionName);
        [$input, $sharedRuntime] = $this->prepareInput($workflowName, $formData, $preloadedRuntime);
        $processed = [];
        $rejected = [];
        $actorId = $actor instanceof User ? $actor->getId() : null;

        foreach ($ids as $id) {
            try {
                $currentActor = $actor;
                if (null !== $actorId && !$this->entityManager->contains($actor)) {
                    $currentActor = $this->entityManager->find(User::class, $actorId) ?? $actor;
                }

                $subject = $this->findSubject($workflowName, $id);
                if (null === $subject) {
                    $rejected[] = [
                        'id' => $id,
                        'label' => sprintf('%s #%d', ucfirst($this->label($workflowName)), $id),
                        'message' => 'Élément introuvable.',
                    ];
                    continue;
                }

                $label = $this->subjectLabel($subject);

                if (
                    self::DPE_PARCOURS === $workflowName
                    && $subject instanceof DpeParcours
                    && !$this->campagneAccessibilityService->canExecuteTransition(
                        $transitionName,
                        $metadata,
                        $subject->getCampagneCollecte(),
                    )
                ) {
                    $rejected[] = [
                        'id' => $id,
                        'label' => $label,
                        'message' => $this->campagneAccessibilityService->getTransitionDisabledReason(
                                $transitionName,
                                $metadata,
                                $subject->getCampagneCollecte(),
                            ) ?? 'Cette action n’est pas autorisée dans la période actuelle.',
                    ];
                    continue;
                }

                $previousPlace = array_key_first($workflow->getMarking($subject)->getPlaces()) ?? 'inconnue';

                try {
                    $runtime = array_merge($sharedRuntime, ['previous_place' => $previousPlace]);
                    $context = $this->contextNormalizer->normalize(
                        workflow: $workflow,
                        transitionName: $transitionName,
                        actor: $currentActor,
                        input: $input,
                    )->withRuntime($runtime);

                    $runItem = function () use ($workflow, $subject, $transitionName, $context, $currentActor, $previousPlace, $metadata, $request, $input, $runtime): void {
                        $this->operationExecutor->execute($workflow, $subject, $transitionName, $context);
                        $this->dispatchHistory(
                            $subject,
                            $currentActor,
                            $previousPlace,
                            (string)($metadata['type'] ?? 'valide'),
                            $request,
                            $input,
                            $runtime,
                        );
                        $this->entityManager->flush();
                    };

                    if (self::CHANGE_RF === $workflowName) {
                        RemplissageSuspension::sansRecalcul($runItem);
                    } else {
                        $runItem();
                    }

                    $processed[] = ['id' => $id, 'label' => $label];
                } catch (OperationNotExecutableException $exception) {
                    $rejected[] = [
                        'id' => $id,
                        'label' => $label,
                        'message' => $this->formatNotExecutableMessage($workflowName, $transitionName, $subject, $exception),
                    ];
                } catch (\Throwable $exception) {
                    $rejected[] = [
                        'id' => $id,
                        'label' => $label,
                        'message' => $exception->getMessage(),
                    ];
                }
            } finally {
                if ($this->entityManager->isOpen()) {
                    $this->entityManager->clear();
                }
            }
        }

        return new BulkWorkflowResult($processed, $rejected, $sharedRuntime);
    }

    private function formatNotExecutableMessage(
        string                            $workflowName,
        string                            $transitionName,
        DpeParcours|FicheMatiere|ChangeRf $subject,
        OperationNotExecutableException   $exception,
    ): string
    {
        $inspection = $exception->inspection;

        if (OperationStatus::Forbidden === $inspection->status) {
            return 'Vous n’êtes pas autorisé à exécuter cette opération sur cet élément.';
        }

        if (OperationStatus::Blocked === $inspection->status) {
            $messages = [];
            foreach ($inspection->blockers as $blocker) {
                if (!$blocker->isBlocking()) {
                    continue;
                }

                $replacements = [];
                foreach ($blocker->parameters as $key => $value) {
                    if (is_scalar($value)) {
                        $replacements[(string)$key] = (string)$value;
                    }
                }

                $messages[] = [] !== $replacements
                    ? strtr($blocker->message, $replacements)
                    : $blocker->message;
            }

            if ([] !== $messages) {
                return implode(' ', array_unique($messages));
            }
        }

        if (self::DPE_PARCOURS_PUBLICATION === $workflowName && $subject instanceof DpeParcours) {
            $validationPlace = $subject->getEtatValidationPlace() ?? 'inconnu';
            if (
                in_array($transitionName, ['programmer_publication_offre', 'publier_offre', 'programmer_republication_offre', 'republier_offre'], true)
                && !$subject->isEligiblePublicationOffre()
            ) {
                return sprintf(
                    'Parcours non éligible à la publication de l’offre dans son état de validation actuel (%s).',
                    $validationPlace,
                );
            }

            if (
                in_array($transitionName, ['programmer_publication_maquettes', 'publier_maquettes'], true)
                && !$subject->isEligiblePublicationMaquettes()
            ) {
                return sprintf(
                    'Parcours non éligible à la publication des maquettes dans son état de validation actuel (%s).',
                    $validationPlace,
                );
            }
        }

        return 'Cette action n’est pas disponible dans l’état actuel de cet élément.';
    }

    private function workflow(string $workflowName): WorkflowInterface
    {
        return match ($workflowName) {
            self::DPE_PARCOURS => $this->dpeParcoursWorkflow,
            self::DPE_PARCOURS_PUBLICATION => $this->dpeParcoursPublicationWorkflow,
            self::FICHE => $this->ficheWorkflow,
            self::CHANGE_RF => $this->changeRfWorkflow,
            default => throw new \InvalidArgumentException('Workflow non pris en charge.'),
        };
    }

    private function findSubject(string $workflowName, int $id): DpeParcours|FicheMatiere|ChangeRf|null
    {
        return match ($workflowName) {
            self::DPE_PARCOURS, self::DPE_PARCOURS_PUBLICATION => $this->dpeParcoursRepository->find($id),
            self::FICHE => $this->ficheMatiereRepository->find($id),
            self::CHANGE_RF => $this->changeRfRepository->find($id),
            default => null,
        };
    }

    private function subjectLabel(DpeParcours|FicheMatiere|ChangeRf $subject): string
    {
        return match (true) {
            $subject instanceof DpeParcours => $subject->getParcours()?->getDisplay() ?? sprintf('Parcours #%d', $subject->getId()),
            $subject instanceof FicheMatiere => $subject->getLibelle(),
            $subject instanceof ChangeRf => $subject->getFormation()?->getDisplay() ?? sprintf('Demande #%d', $subject->getId()),
        };
    }

    /**
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $preloadedRuntime
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private function prepareInput(string $workflowName, array $formData, array $preloadedRuntime = []): array
    {
        $runtime = [];

        if (self::DPE_PARCOURS === $workflowName) {
            $pv = $this->upload($formData['uploadPv'] ?? null);
            $note = $this->upload($formData['uploadArgumentaire'] ?? null);
            unset($formData['uploadPv'], $formData['uploadArgumentaire']);
            $runtime = [
                'pv_file_name' => $pv['stored'] ?? $this->sanitizedRuntimeFilename($preloadedRuntime['pv_file_name'] ?? null),
                'pv_original_file_name' => $pv['original'] ?? $this->sanitizedRuntimeText($preloadedRuntime['pv_original_file_name'] ?? null),
                'note_file_name' => $note['stored'] ?? $this->sanitizedRuntimeFilename($preloadedRuntime['note_file_name'] ?? null),
                'note_original_file_name' => $note['original'] ?? $this->sanitizedRuntimeText($preloadedRuntime['note_original_file_name'] ?? null),
            ];
        }

        if (self::CHANGE_RF === $workflowName) {
            $file = $this->upload($formData['file'] ?? null);
            unset($formData['file']);
            $runtime = [
                'file_name' => $file['stored'] ?? ($this->sanitizedRuntimeFilename($preloadedRuntime['file_name'] ?? null) ?? ''),
                'original_file_name' => $file['original'] ?? $this->sanitizedRuntimeText($preloadedRuntime['original_file_name'] ?? null),
            ];
        }

        return [$formData, $runtime];
    }

    private function sanitizedRuntimeFilename(mixed $value): ?string
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        return basename($value);
    }

    private function sanitizedRuntimeText(mixed $value): ?string
    {
        return is_string($value) && '' !== trim($value) ? $value : null;
    }

    /** @return array{stored: string, original: string}|null */
    private function upload(mixed $file): ?array
    {
        if (!$file instanceof UploadedFile) {
            return null;
        }

        $uploaded = $this->secureUploadService->upload($file, 'conseils');

        return [
            'stored' => $uploaded->getStoredFilename(),
            'original' => $uploaded->getOriginalFilename(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $runtime
     */
    private function dispatchHistory(
        DpeParcours|FicheMatiere|ChangeRf $subject,
        UserInterface $actor,
        string $previousPlace,
        string $operationType,
        Request $request,
        array $input,
        array $runtime,
    ): void {
        if ($subject instanceof DpeParcours && null !== $subject->getParcours()) {
            $event = new HistoriqueParcoursEvent(
                $subject->getParcours(),
                $actor,
                $previousPlace,
                $operationType,
                $request,
                $runtime['pv_file_name'] ?? null,
                $runtime['note_file_name'] ?? null,
                $runtime['pv_original_file_name'] ?? null,
                $runtime['note_original_file_name'] ?? null,
                $input,
            );
            $this->eventDispatcher->dispatch($event, HistoriqueParcoursEvent::ADD_HISTORIQUE_PARCOURS);
        }

        if ($subject instanceof FicheMatiere) {
            $event = new HistoriqueFicheMatiereEvent(
                $subject,
                $actor,
                $previousPlace,
                $operationType,
                $request,
            );
            $this->eventDispatcher->dispatch($event, HistoriqueFicheMatiereEvent::ADD_HISTORIQUE_FICHE_MATIERE);
        }
    }
}
