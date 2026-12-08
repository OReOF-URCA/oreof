<?php

namespace App\Twig\Components;

use App\Classes\GetDpeParcours;
use App\Classes\ValidationProcess;
use App\Classes\ValidationPublicationProcess;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\ParcoursVersioning;
use App\Enums\TypeModificationDpeEnum;
use App\Repository\HistoriqueFormationRepository;
use App\Repository\HistoriqueParcoursRepository;
use App\Utils\Access;
use Dannebicque\WorkflowOperationsBundle\Model\OperationBlocker;
use Dannebicque\WorkflowOperationsBundle\Model\OperationStatus;
use Dannebicque\WorkflowOperationsBundle\Operation\WorkflowOperationInspector;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\LiveResponder;
use Symfony\UX\TwigComponent\Attribute\PostMount;

#[AsLiveComponent]
final class ParcoursHeader
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public array $validationSteps = [];

    #[LiveProp(writable: true)]
    public array $validationOptions = [];

    #[LiveProp]
    public array $processSteps = [];

    #[LiveProp(writable: true)]
    public array $process = [];

    #[LiveProp(writable: true)]
    public array $publicationSteps = [];

    #[LiveProp(writable: true)]
    public array $publicationOptions = [];

    #[LiveProp]
    public array $publicationProcess = [];

    public ?Parcours $parcours = null;
    public ?Formation $formation = null;

    public int $progressPercentage = 50;
    public int $completedSteps = 0;
    public ?DpeParcours $dpeParcours = null;
    public string $place = '';
    public string $publicationPlace = 'non_publie';
    #[LiveProp(writable: true)]
    public ?int $parcoursId = null;
    #[LiveProp(writable: true)]
    public ?int $formationId = null;
    private array $historiques = [];

    public function __construct(
        private readonly UrlGeneratorInterface                     $urlGenerator,
        private readonly LiveResponder                             $responder,
        private readonly HistoriqueFormationRepository $historiqueFormationRepository,
        private readonly HistoriqueParcoursRepository              $historiqueParcoursRepository,
        private readonly ValidationProcess                         $validationProcess,
        private readonly ValidationPublicationProcess              $validationPublicationProcess,
        private readonly WorkflowOperationInspector                $operationInspector,
        private readonly AuthorizationCheckerInterface             $authorizationChecker,
        private readonly \App\Service\CampagneAccessibilityService $campagneAccessibilityService,
        #[Target('dpeParcours')]
        private readonly WorkflowInterface                         $dpeParcoursWorkflow,
        #[Target('dpeParcoursPublication')]
        private readonly WorkflowInterface                         $dpeParcoursPublicationWorkflow,
        private readonly EntityManagerInterface                    $em,
    )
    {
        $this->process = $this->validationProcess->getProcess();
        $this->publicationProcess = $this->validationPublicationProcess->getProcess();
    }

    #[PostMount]
    public function postMount(): void
    {
        if ($this->parcoursId !== null) {
            $this->parcours = $this->em->getRepository(Parcours::class)->find($this->parcoursId);
        }
        if ($this->formationId !== null) {
            $this->formation = $this->em->getRepository(Formation::class)->find($this->formationId);
        }

        $isClassique = $this->formation?->isClassique() ?? true;
        $this->process = $this->validationProcess->getProcess($isClassique);
        $this->publicationProcess = $this->validationPublicationProcess->getProcess();

        $this->init();
        $this->getHistorique($isClassique);
        $this->initPublicationSteps();
        $this->validationOptions = $this->getVisibleValidationOptions();
        $this->publicationOptions = $this->getVisiblePublicationOptions();
    }

    private function getVisibleValidationOptions(): array
    {
        if ($this->dpeParcours === null) {
            return [];
        }

        $options = $this->validationProcess->getOptionsForStep($this->dpeParcours);
        $campagne = $this->dpeParcours->getCampagneCollecte();

        foreach ($options as $transition => &$option) {
            if ($this->campagneAccessibilityService->shouldHideTransition(
                (string)$transition,
                $option['metadata'] ?? [],
                $campagne,
            )) {
                unset($options[$transition]);
                continue;
            }

            $inspection = $this->operationInspector->inspect(
                $this->dpeParcoursWorkflow,
                $this->dpeParcours,
                $transition,
            );

            if (in_array($inspection->status, [OperationStatus::Forbidden, OperationStatus::Unavailable], true)) {
                unset($options[$transition]);
                continue;
            }

            $option['operation_status'] = $inspection->status->value;
            $option['blocking_count'] = count(array_filter(
                $inspection->blockers->all(),
                static fn (OperationBlocker $blocker): bool => $blocker->isBlocking(),
            ));
        }
        unset($option);

        return $options;
    }

    private function getVisiblePublicationOptions(): array
    {
        if ($this->dpeParcours === null || !$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            return [];
        }

        $options = $this->validationPublicationProcess->getOptionsForStep($this->dpeParcours);

        foreach ($options as $transition => &$option) {
            $inspection = $this->operationInspector->inspect(
                $this->dpeParcoursPublicationWorkflow,
                $this->dpeParcours,
                $transition,
            );

            if (in_array($inspection->status, [OperationStatus::Forbidden, OperationStatus::Unavailable], true)) {
                unset($options[$transition]);
                continue;
            }

            $option['operation_status'] = $inspection->status->value;
            $option['blocking_count'] = count(array_filter(
                $inspection->blockers->all(),
                static fn(OperationBlocker $blocker): bool => $blocker->isBlocking(),
            ));
        }
        unset($option);

        return $options;
    }

    private function init(): void
    {
        $this->dpeParcours = GetDpeParcours::getFromParcours($this->parcours);
        $this->place = $this->getPlace();
        $this->publicationPlace = $this->getPublicationPlace();
    }

    public function isEditable(): bool
    {
        return Access::isEditable($this->dpeParcours);
    }

    private function getPlace(): string
    {
        if (null === $this->dpeParcours) {
            return 'initialisation_dpe';
        }

        return array_key_first($this->dpeParcoursWorkflow->getMarking($this->dpeParcours)->getPlaces())
            ?? 'initialisation_dpe';
    }

    private function getPublicationPlace(): string
    {
        if (null === $this->dpeParcours) {
            return 'non_publie';
        }

        return $this->dpeParcours->getEtatPublicationPlace();
    }

    private function initPublicationSteps(): void
    {
        $this->publicationSteps = [];
        if (null === $this->dpeParcours) {
            return;
        }

        $place = $this->publicationPlace;
        foreach ($this->publicationProcess as $stepKey => $meta) {
            $label = is_array($meta) ? ($meta['label'] ?? $stepKey) : $stepKey;
            $status = match ($place) {
                'non_publie' => $stepKey === 'non_publie' ? 'active' : 'pending',
                'a_publier_offre' => match ($stepKey) {
                    'non_publie' => 'completed',
                    'a_publier_offre' => 'active',
                    default => 'pending',
                },
                'publie_offre' => match ($stepKey) {
                    'non_publie', 'a_publier_offre' => 'completed',
                    'publie_offre' => 'active',
                    default => 'pending',
                },
                'a_republier_offre' => match ($stepKey) {
                    'non_publie', 'a_publier_offre' => 'completed',
                    'publie_offre' => 'reserved',
                    default => 'pending',
                },
                'a_publier_maquettes' => match ($stepKey) {
                    'non_publie', 'a_publier_offre', 'publie_offre' => 'completed',
                    'a_publier_maquettes' => 'active',
                    default => 'pending',
                },
                'publie_maquettes' => 'completed',
                default => 'pending',
            };

            $this->publicationSteps[$stepKey] = [
                'key' => $stepKey,
                'label' => $label,
                'status' => $status,
            ];
        }
    }

    public function getHistorique(?bool $isClassique = null): void
    {
        if (null === $this->dpeParcours) {
            return;
        }

        $isClassique ??= $this->formation?->isClassique() ?? true;

        $entriesParcours = $this->historiqueParcoursRepository->findBy(['parcours' => $this->parcours], ['created' => 'ASC']);
        $entriesFormation = $this->historiqueFormationRepository->findBy(['formation' => $this->formation], ['created' => 'ASC']);

        $entries = array_merge($entriesParcours, $entriesFormation);

        usort($entries, static function ($a, $b): int {
            $tsA = $a->getCreated() ? $a->getCreated()->getTimestamp() : 0;
            $tsB = $b->getCreated() ? $b->getCreated()->getTimestamp() : 0;
            if ($tsA !== $tsB) {
                return $tsA <=> $tsB;
            }

            return ($a->getId() ?? 0) <=> ($b->getId() ?? 0);
        });

        $map = [];
        foreach ($entries as $entry) {
            $key = $entry->getEtape();
            $entryTimestamp = $entry->getCreated() ? $entry->getCreated()->getTimestamp() : 0;

            if (!isset($map[$key])) {
                $map[$key] = $entry;
            } else {
                $existingTs = $map[$key]->getCreated() ? $map[$key]->getCreated()->getTimestamp() : 0;
                if ($entryTimestamp >= $existingTs) {
                    $map[$key] = $entry;
                }
            }
        }

        $this->historiques = $map;

        $circuit = $this->resolveValidationCircuit($isClassique, $entries);
        $this->processSteps = $this->validationProcess->getStepperProcess($circuit);

        // Construire les étapes ordonnées à partir du circuit actif
        $ordered = array_keys($this->processSteps);
        $currentIndex = array_search($this->place, $ordered, true);
        $terminalPlaces = ['valide_cfvu', 'valide_sans_cfvu', 'valide_ses'];

        $this->validationSteps = [];
        foreach ($ordered as $i => $stepKey) {
            $label = is_array($this->processSteps[$stepKey] ?? null) ? ($this->processSteps[$stepKey]['label'] ?? $stepKey) : $stepKey;
            $status = 'pending';

            if ($currentIndex === false) {
                // pas de place connue dans ce stepper : se baser uniquement sur l'historique
                $status = (isset($this->historiques[$stepKey]) && $this->historiques[$stepKey]->getCreated()) ? 'completed' : 'pending';
            } else {
                if ($i < $currentIndex) {
                    $hasHistory = isset($this->historiques[$stepKey]) && $this->historiques[$stepKey]->getCreated();
                    $isImplicitlyCompleted = in_array($circuit, ['tacite', 'sans_cfvu'], true);
                    $status = ($hasHistory || $isImplicitlyCompleted) ? 'completed' : 'pending';
                } elseif ($i === $currentIndex) {
                    $status = in_array($this->place, $terminalPlaces, true) ? 'completed' : 'active';
                }
            }

            $this->validationSteps[$stepKey] = [
                'key' => $stepKey,
                'label' => $label,
                'status' => $status,
            ];
        }

        $this->completedSteps = $this->getCompletedSteps();
        $this->progressPercentage = (int)round($this->getProgressPercentage());
    }

    /**
     * @param array<int, mixed> $entries
     */
    private function resolveValidationCircuit(bool $isClassique, array $entries): string
    {
        if (!$isClassique) {
            return 'non_classique';
        }

        if (in_array($this->place, ['en_cours_redaction_ss_cfvu', 'soumis_central_sans_cfvu', 'valide_sans_cfvu'], true)) {
            return 'sans_cfvu';
        }

        if ($this->place === 'tacite_reconduction') {
            return 'tacite';
        }

        if (in_array($this->place, ['soumis_central', 'soumis_cfvu', 'valide_cfvu'], true)
            && $this->isTaciteValidationFlow($entries)
        ) {
            return 'tacite';
        }

        return 'classique';
    }

    /**
     * @param array<int, mixed> $entries
     */
    private function isTaciteValidationFlow(array $entries): bool
    {
        $isTacite = false;

        foreach ($entries as $entry) {
            $etape = $entry->getEtape();
            $etat = (string)$entry->getEtat();

            if (in_array($etape, ['tacite_reconduction', 'valide_sans_cfvu'], true)
                && in_array($etat, ['valider', 'valide'], true)
            ) {
                $isTacite = true;
                continue;
            }

            if (in_array($etape, [
                    'en_cours_redaction',
                    'soumis_parcours',
                    'soumis_dpe_composante',
                    'soumis_conseil',
                    'en_cours_redaction_ss_cfvu',
                ], true)
                || in_array($etat, ['reserver', 'reserve', 'reouvrir'], true)
                || str_starts_with($etat, 'reouvr')
            ) {
                $isTacite = false;
            }
        }

        return $isTacite;
    }

    public function getCompletedSteps(): int
    {
        return count(array_filter($this->validationSteps, fn($step) => $step['status'] === 'completed'));
    }

    public function getProgressPercentage(): float
    {
        $total = count($this->validationSteps);
        if ($total === 0) {
            return 0;
        }
        return ($this->getCompletedSteps() / $total) * 100;
    }

    #[LiveAction]
    public function reouvrir(#[LiveArg] string $key): void
    {
        $url = match ($key) {
            'reouvrir_dpe' => $this->urlGenerator->generate('app_actualite_index', [
                'parcours' => $this->parcoursId,
            ]),
            'historique' => $this->urlGenerator->generate('app_actualite_new', [
                'parcours' => $this->parcoursId,
            ]),
            default => null,
        };

        if ($url === null) {
            return;
        }

        // Event envoyé au navigateur \=\> un controller Stimulus ouvre modal_wrapper
        $this->responder->dispatchBrowserEvent('modal:open', [
            'url' => $url,
            'type' => $key,
            'size' => 'lg',
        ]);

    }
    public function status(string $transition): string
    {
        return $this->dateHistorique($transition) === '- à venir -' ? 'pending' : 'completed';
    }

    public function dateHistorique(string $transition): string
    {
        if (array_key_exists($transition, $this->historiques)) {
            if ($this->historiques[$transition]->getEtape() === 'soumis_conseil'
                && in_array($this->dpeParcours->getEtatReconduction(), [
                    TypeModificationDpeEnum::MODIFICATION_MCCC,
                    TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE,
                ], true)
            ) {
                $complements = $this->historiques[$transition]->getComplements() ?? [];
                $hasPv = isset($complements['fichier']) && '' !== trim((string) $complements['fichier']);
                $hasLaissezPasser = filter_var(
                    $complements['laisserPasser'] ?? false,
                    FILTER_VALIDATE_BOOL,
                );

                if (!$hasPv && !$hasLaissezPasser) {
                    return '- à venir -';
                }
            }

            return $this->historiques[$transition]->getDate() !== null ? $this->historiques[$transition]->getDate()->format('d/m/Y') : '- à venir -';
        }
        return '- à venir -';
    }

    /**
     * @return list<ParcoursVersioning>
     */
    public function getVersions(): array
    {
        if ($this->parcours === null) {
            return [];
        }

        return $this->em->getRepository(ParcoursVersioning::class)->findLastVersion($this->parcours);
    }

    public function isReouvert(): bool
    {
        return $this->dpeParcours !== null && $this->dpeParcours->isReouvert();
    }
}

