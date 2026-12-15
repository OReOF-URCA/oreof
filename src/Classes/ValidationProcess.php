<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/ValidationProcess.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 19/07/2023 17:01
 */

namespace App\Classes;

use App\Entity\DpeParcours;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Workflow\WorkflowInterface;

class ValidationProcess extends AbstractValidationProcess
{
    private readonly OptionsResolver $placeMetaResolver;
    private readonly OptionsResolver $transitionMetaResolver;

    public function __construct(protected WorkflowInterface $dpeParcoursWorkflow)
    {
        $this->placeMetaResolver = $this->createPlaceMetaResolver();
        $this->transitionMetaResolver = $this->createTransitionMetaResolver();

        $places = $dpeParcoursWorkflow->getDefinition()->getPlaces();
        $data = [];
        $dataAll = [];
        foreach ($places as $place) {
            $meta = $this->normalizePlaceMeta(
                $dpeParcoursWorkflow->getMetadataStore()->getPlaceMetadata($place),
                $place,
                $this->placeMetaResolver
            );
            if (array_key_exists('process', $meta) && (bool)$meta['process'] === true) {
                $data[$place] = $meta;
            }

            $dataAll[$place] = $meta;
        }

        $this->transitionsAll = [];
        $transitions = $this->dpeParcoursWorkflow->getDefinition()->getTransitions();
        foreach ($transitions as $trans) {
            $this->transitionsAll[$trans->getName()] = $trans;
        }

        $this->processAll = $dataAll;
        $this->process = $data;
    }

    public const ETAPES_COMPOSANTE = [
        'en_cours_redaction',
        'tacite_reconduction',
        'soumis_parcours',
        'soumis_dpe_composante',
        'soumis_conseil',
        'en_cours_redaction_ss_cfvu',
        'valide_sans_cfvu',
    ];

    public const ETAPES_CLASSIQUE = [
        'en_cours_redaction',
        'soumis_parcours',
        'soumis_dpe_composante',
        'soumis_conseil',
        'soumis_central',
        'soumis_cfvu',
        'valide_cfvu',
    ];

    public const ETAPES_TACITE_RECONDUCTION = [
        'tacite_reconduction',
        'soumis_central',
        'soumis_cfvu',
        'valide_cfvu',
    ];

    public const ETAPES_SANS_CFVU = [
        'en_cours_redaction_ss_cfvu',
        'soumis_central_sans_cfvu',
        'valide_sans_cfvu',
    ];

    public const ETAPES_NON_CLASSIQUE = [
        'en_cours_redaction',
        'soumis_central',
        'valide_ses',
    ];

    public function getProcess(?bool $isClassique = true): array
    {
        if ($isClassique === false) {
            return array_intersect_key($this->process, array_flip(self::ETAPES_NON_CLASSIQUE));
        }

        return array_diff_key($this->process, ['valide_ses' => true]);
    }

    /**
     * Retourne les étapes ordonnées du stepper selon le circuit ('classique', 'tacite', 'sans_cfvu', 'non_classique').
     *
     * @return array<string, array<string, mixed>>
     */
    public function getStepperProcess(string $circuit = 'classique'): array
    {
        $keys = match ($circuit) {
            'non_classique' => self::ETAPES_NON_CLASSIQUE,
            'tacite' => self::ETAPES_TACITE_RECONDUCTION,
            'sans_cfvu' => self::ETAPES_SANS_CFVU,
            default => self::ETAPES_CLASSIQUE,
        };

        $steps = [];
        foreach ($keys as $key) {
            if (isset($this->processAll[$key])) {
                $steps[$key] = $this->processAll[$key];
            }
        }

        return $steps;
    }

    public function getProcessComposante(): array
    {
        return array_intersect_key($this->processAll, array_flip(self::ETAPES_COMPOSANTE));
    }

    public function getMetaFromTransition(string $transition): array
    {
        $transitions = $this->dpeParcoursWorkflow->getDefinition()->getTransitions();
        foreach ($transitions as $trans) {
            if ($trans->getName() === $transition) {
                return $this->normalizeTransitionMeta(
                    $this->dpeParcoursWorkflow->getMetadataStore()->getTransitionMetadata($trans),
                    $trans->getName(),
                    $this->transitionMetaResolver
                );
            }
        }

        return [];
    }

    public function getOptionsForStep(DpeParcours $dpeParcours): array
    {
        $enabled = [];

        $transitions = $this->dpeParcoursWorkflow->getDefinition()->getTransitions();
        foreach ($transitions as $t) {
            if ($this->dpeParcoursWorkflow->can($dpeParcours, $t->getName())) {
                $enabled[] = $t;
            }
        }

        $options = [];
        foreach ($enabled as $trans) {
            $meta = $this->normalizeTransitionMeta(
                $this->dpeParcoursWorkflow->getMetadataStore()->getTransitionMetadata($trans),
                $trans->getName(),
                $this->transitionMetaResolver
            );
            $name = $trans->getName();
            $options[$name] = [
                'label' => $meta['label'],
                'metadata' => $meta,
            ];
        }

        return $options;
    }

    public function getNextStepFromPlace(string $currentPlace): ?array
    {
        $transitions = $this->dpeParcoursWorkflow->getDefinition()->getTransitions();

        // On privilégie le flux "normal" de validation quand il existe.
        foreach ($transitions as $transition) {
            if (!in_array($currentPlace, (array)$transition->getFroms(), true)) {
                continue;
            }

            $meta = $this->dpeParcoursWorkflow->getMetadataStore()->getTransitionMetadata($transition);
            if (($meta['type'] ?? null) !== 'valider') {
                continue;
            }

            $to = (array)$transition->getTos();
            if ($to === []) {
                continue;
            }

            return [
                'transition' => $transition->getName(),
                'to' => $to[0],
            ];
        }

        // Fallback: première transition disponible dans la définition.
        foreach ($transitions as $transition) {
            if (!in_array($currentPlace, (array)$transition->getFroms(), true)) {
                continue;
            }

            $to = (array)$transition->getTos();
            if ($to === []) {
                continue;
            }

            return [
                'transition' => $transition->getName(),
                'to' => $to[0],
            ];
        }

        return null;
    }

    /**
     * @param iterable<DpeParcours> $allParcours
     * @return array{statistiques: array<string, array{nbParcours: int, formations: list<int>, nbDiplomeNational: int, nbDiplomeEtablissement: int}>, kpis: array{total: int, enRedaction: int, composante: int, central: int, cfvu: int, valide: int}}
     */
    public function computeStatsAndKpis(iterable $allParcours): array
    {
        $statistiques = [];
        $kpis = [
            'total' => 0,
            'enRedaction' => 0,
            'composante' => 0,
            'central' => 0,
            'cfvu' => 0,
            'valide' => 0,
        ];

        foreach ($allParcours as $parcours) {
            $etat = $parcours->getEtatValidationPlace();
            if ($etat === null) {
                continue;
            }

            if (!isset($statistiques[$etat])) {
                $statistiques[$etat] = [
                    'nbParcours' => 0,
                    'formations' => [],
                    'nbDiplomeNational' => 0,
                    'nbDiplomeEtablissement' => 0,
                ];
            }

            $statistiques[$etat]['nbParcours']++;
            $formation = $parcours->getParcours()?->getFormation() ?? $parcours->getFormation();
            if ($formation !== null) {
                $formationId = $formation->getId();
                if ($formationId !== null && !in_array($formationId, $statistiques[$etat]['formations'], true)) {
                    $statistiques[$etat]['formations'][] = $formationId;
                }
                if ($formation->isClassique()) {
                    $statistiques[$etat]['nbDiplomeNational']++;
                } else {
                    $statistiques[$etat]['nbDiplomeEtablissement']++;
                }
            }

            $kpis['total']++;
            match (true) {
                in_array($etat, ['initialisation_dpe', 'autorisation_saisie', 'en_cours_redaction', 'tacite_reconduction', 'en_cours_redaction_ss_cfvu'], true) => $kpis['enRedaction']++,
                in_array($etat, ['soumis_parcours', 'soumis_dpe_composante', 'soumis_conseil', 'soumis_conseil_reserve', 'soumis_dpe_composante_reserve_cfvu'], true) => $kpis['composante']++,
                in_array($etat, ['soumis_central', 'soumis_central_sans_cfvu', 'soumis_central_reserve_cfvu'], true) => $kpis['central']++,
                $etat === 'soumis_cfvu' => $kpis['cfvu']++,
                in_array($etat, ['valide_cfvu', 'valide_sans_cfvu', 'valide_ses'], true) => $kpis['valide']++,
                default => null,
            };
        }

        return [
            'statistiques' => $statistiques,
            'kpis' => $kpis,
        ];
    }
}
