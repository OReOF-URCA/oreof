<?php

namespace App\Service;

use App\Classes\ValidationProcess;
use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Construit la table DataTable des DpeParcours et la liste des actions en lot visibles
 * pour une étape de validation donnée (partagée entre validation admin et composante).
 */
class DpeParcoursTableFactory
{
    public function __construct(
        private readonly ValidationProcess            $validationProcess,
        private readonly CampagneAccessibilityService $campagneAccessibilityService,
        #[Target('dpeParcours')]
        private readonly WorkflowInterface            $dpeParcoursWorkflow,
    )
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function create(
        CampagneCollecte $campagneCollecte,
        string           $etat,
        ?Composante      $composante,
        bool             $includeCoherence = false,
        bool             $enableSelection = true,
    ): array
    {
        $builder = new DataTableBuilder();
        $builder
            ->addBaseWhere('IDENTITY(e.campagneCollecte) = :campagneCollecteId')
            ->addBaseParameter('campagneCollecteId', $campagneCollecte->getId())
            ->addBaseWhere('JSON_CONTAINS(e.etatValidation, :etatDpe) = 1')
            ->addBaseParameter('etatDpe', json_encode([$etat => 1]));

        if ($composante !== null) {
            $builder
                ->addBaseWhere('IDENTITY(formation_0.composantePorteuse) = :composanteId')
                ->addBaseParameter('composanteId', $composante->getId());
        }

        $builder
            ->setEntity(DpeParcours::class)
            ->setPerPage(20)
            ->setDefaultSort('formation.composantePorteuse.libelle');

        if ($enableSelection) {
            $builder->enableCheckboxSelection([
                'name' => 'parcours[]',
                'valueField' => 'id',
                'inputClass' => 'validation-dpe-item',
                'allId' => 'validation-dpe-all',
            ]);
        }

        $builder
            ->addColumn('formation.composantePorteuse.libelle', [
                'label' => 'Composante',
                'sortable' => true,
                'filterable' => true,
                'sort_expression' => 'composantePorteuse_1.libelle',
                'filter_expression' => 'composantePorteuse_1.libelle',
                'template' => 'validation/datatable/_composante.html.twig',
                'class' => 'min-w-[12rem]',
            ])
            ->addColumn('parcours.libelle', [
                'label' => 'Formation / Parcours',
                'sortable' => true,
                'filterable' => true,
                'searchable' => true,
                'template' => 'validation/datatable/_formation_compact.html.twig',
                'class' => 'min-w-[20rem]',
            ])
            ->addColumn('etatValidation', [
                'label' => 'Suivi',
                'sortable' => false,
                'filterable' => true,
                'searchable' => false,
                'template' => 'validation/datatable/_suivi_compact.html.twig',
                'class' => 'min-w-[15rem]',
            ])
            ->addColumn('parcours.id', [
                'label' => 'BCC',
                'sortable' => false,
                'filterable' => false,
                'searchable' => false,
                'template' => 'validation/datatable/_bcc.html.twig',
                'class' => 'min-w-[8rem]',
            ])
            ->addColumn('formation.id', [
                'label' => 'MCCC',
                'sortable' => false,
                'filterable' => true,
                'searchable' => false,
                'template' => 'validation/datatable/_maquette.html.twig',
                'class' => 'min-w-[8rem]',
            ])
            ->addColumn('parcours.remplissage', [
                'label' => 'Remplissage',
                'sortable' => true,
                'filterable' => true,
                'searchable' => false,
                'template' => 'validation/datatable/_remplissage.html.twig',
            ]);

        if ($includeCoherence) {
            $builder->addColumn('parcours.coherenceAnalyse', [
                'label' => 'Cohérence',
                'sortable' => false,
                'filterable' => false,
                'searchable' => false,
                'template' => 'validation/datatable/_coherence.html.twig',
                'class' => 'min-w-[9rem]',
            ]);
        }

        return $builder
            ->addColumn('id', [
                'label' => 'Actions',
                'sortable' => false,
                'filterable' => false,
                'searchable' => false,
                'template' => 'validation/datatable/_actions.html.twig',
                'class' => 'text-right min-w-[11rem]',
            ])
            ->build();
    }

    /**
     * Collecte l'ensemble des transitions affichables en lot sur la liste (y compris en cas de mélange classique / non classique)
     * en excluant les transitions masquées par la timeline.
     *
     * @param array<int, DpeParcours> $allParcours
     * @return array<string, array{meta: array<string, mixed>}>
     */
    public function collectBulkTransitions(array $allParcours, CampagneCollecte $campagneCollecte): array
    {
        $bulkTransitions = [];

        foreach ($allParcours as $dpeParcours) {
            foreach ($this->dpeParcoursWorkflow->getEnabledTransitions($dpeParcours) as $transition) {
                $name = $transition->getName();
                if (isset($bulkTransitions[$name])) {
                    continue;
                }

                $rawMeta = $this->dpeParcoursWorkflow->getMetadataStore()->getTransitionMetadata($transition);
                if (!array_key_exists('type', $rawMeta) || ($rawMeta['display'] ?? true) === false) {
                    continue;
                }

                $meta = array_merge($this->validationProcess->getMetaFromTransition($name), $rawMeta);
                if ($this->campagneAccessibilityService->shouldHideTransition($name, $meta, $campagneCollecte)) {
                    continue;
                }

                $bulkTransitions[$name] = [
                    'meta' => $meta,
                ];
            }
        }

        return $bulkTransitions;
    }
}
