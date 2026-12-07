<?php

declare(strict_types=1);

namespace App\Controller;

use App\Classes\ValidationPublicationProcess;
use App\Entity\DpeParcours;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\ComposanteRepository;
use App\Repository\DpeParcoursRepository;
use App\Service\DataTableBuilder;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

#[Route('/publication/administration/', name: 'app_publication_')]
#[IsGranted('ROLE_ADMIN')]
final class PublicationValidationController extends BaseController
{
    #[Route('dpe', name: 'dpe_index')]
    #[Breadcrumb(menuKey: 'pilotage.publication_dpe')]
    public function index(
        DpeParcoursRepository        $dpeParcoursRepository,
        ComposanteRepository         $composanteRepository,
        ValidationPublicationProcess $validationPublicationProcess,
    ): Response
    {
        $steps = $validationPublicationProcess->getProcessAll();

        $statistiques = [];
        $kpis = [
            'total' => 0,
            'offrePubliee' => 0,
            'maquettesPubliees' => 0,
            'planifie' => 0,
            'eligibleOffreNonPublie' => 0,
            'eligibleMaquettesNonPublie' => 0,
        ];

        $allParcours = $dpeParcoursRepository->findByCampagneCollecte($this->getCampagneCollecte(), null, null);
        foreach ($allParcours as $parcours) {
            $etat = $parcours->getEtatPublicationPlace();
            if (!isset($statistiques[$etat])) {
                $statistiques[$etat] = [
                    'nbParcours' => 0,
                    'formations' => [],
                    'eligibleOffre' => 0,
                    'eligibleMaquettes' => 0,
                ];
            }

            $statistiques[$etat]['nbParcours']++;
            $formationId = $parcours->getParcours()?->getFormation()?->getId();
            if ($formationId !== null && !in_array($formationId, $statistiques[$etat]['formations'], true)) {
                $statistiques[$etat]['formations'][] = $formationId;
            }
            if ($parcours->isEligiblePublicationOffre()) {
                $statistiques[$etat]['eligibleOffre']++;
            }
            if ($parcours->isEligiblePublicationMaquettes()) {
                $statistiques[$etat]['eligibleMaquettes']++;
            }

            $kpis['total']++;
            if ($parcours->isOffrePubliee()) {
                $kpis['offrePubliee']++;
            }
            if ($parcours->isMaquettesPubliees()) {
                $kpis['maquettesPubliees']++;
            }
            if (in_array($etat, ['a_publier_offre', 'a_republier_offre', 'a_publier_maquettes'], true)) {
                $kpis['planifie']++;
            }
            if ($etat === 'non_publie' && $parcours->isEligiblePublicationOffre()) {
                $kpis['eligibleOffreNonPublie']++;
            }
            if (!$parcours->isMaquettesPubliees() && $parcours->isEligiblePublicationMaquettes()) {
                $kpis['eligibleMaquettesNonPublie']++;
            }
        }

        return $this->render('publication/index.html.twig', [
            'composantes' => $composanteRepository->findPorteuse(),
            'steps' => $steps,
            'statistiques' => $statistiques,
            'kpis' => $kpis,
        ]);
    }

    #[Route('dpe/liste', name: 'dpe_liste')]
    public function liste(
        ComposanteRepository         $composanteRepository,
        ValidationPublicationProcess $validationPublicationProcess,
        #[Target('dpeParcoursPublication')]
        WorkflowInterface            $dpeParcoursPublicationWorkflow,
        DpeParcoursRepository        $dpeParcoursRepository,
        DataTableBuilder             $builder,
        Request                      $request,
    ): Response
    {
        $typePublication = $request->query->get('typePublication', $request->query->get('value'));
        if (!is_string($typePublication) || $typePublication === '') {
            return $this->render('publication/_liste_datatable.html.twig', [
                'table' => null,
                'nbFormations' => 0,
                'nbParcours' => 0,
                'etape' => null,
                'process' => null,
                'bulkTransitions' => [],
            ]);
        }

        $idComposante = $request->query->get('composante');
        $composante = (is_string($idComposante) && $idComposante !== '' && $idComposante !== 'all')
            ? $composanteRepository->find($idComposante)
            : null;

        $process = $validationPublicationProcess->getEtapeFromAll($typePublication);
        $allParcours = $dpeParcoursRepository->findByCampagneAndTypePublication(
            $this->getCampagneCollecte(),
            $typePublication,
            $composante,
        );

        $nbParcours = count($allParcours);
        $tFormations = [];
        foreach ($allParcours as $parcours) {
            $formationId = $parcours->getParcours()?->getFormation()?->getId();
            if ($formationId !== null) {
                $tFormations[] = $formationId;
            }
        }
        $nbFormations = count(array_unique($tFormations));

        $campagneCollecte = $this->getCampagneCollecte();
        $builder
            ->addBaseWhere('IDENTITY(e.campagneCollecte) = :campagneCollecteId')
            ->addBaseParameter('campagneCollecteId', $campagneCollecte->getId())
            ->addBaseWhere('JSON_CONTAINS(e.etatPublication, :etatPub) = 1')
            ->addBaseParameter('etatPub', json_encode([$typePublication => 1]));

        if ($composante !== null) {
            $builder
                ->addBaseWhere('IDENTITY(formation_0.composantePorteuse) = :composanteId')
                ->addBaseParameter('composanteId', $composante->getId());
        }

        $table = $builder
            ->setEntity(DpeParcours::class)
            ->setPerPage(20)
            ->setDefaultSort('formation.composantePorteuse.libelle')
            ->enableCheckboxSelection([
                'name' => 'parcours[]',
                'valueField' => 'id',
                'inputClass' => 'validation-dpe-item',
                'allId' => 'validation-dpe-all',
            ])
            ->addColumn('formation.composantePorteuse.libelle', [
                'label' => 'Composante',
                'sortable' => true,
                'filterable' => true,
                'sort_expression' => 'composantePorteuse_1.libelle',
                'filter_expression' => 'composantePorteuse_1.libelle',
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
                'label' => 'Validation administrative',
                'sortable' => false,
                'filterable' => true,
                'searchable' => false,
                'template' => 'validation/datatable/_suivi_compact.html.twig',
                'class' => 'min-w-[15rem]',
            ])
            ->addColumn('etatPublication', [
                'label' => 'Publication & éligibilité',
                'sortable' => false,
                'filterable' => false,
                'searchable' => false,
                'template' => 'publication/datatable/_publication_status.html.twig',
                'class' => 'min-w-[16rem]',
            ])
            ->addColumn('id', [
                'label' => 'Actions',
                'sortable' => false,
                'filterable' => false,
                'searchable' => false,
                'template' => 'publication/datatable/_actions.html.twig',
                'class' => 'text-right min-w-[14rem]',
            ])
            ->build();

        $bulkTransitions = [];
        foreach ($allParcours as $dpeParcours) {
            foreach ($dpeParcoursPublicationWorkflow->getEnabledTransitions($dpeParcours) as $transition) {
                $name = $transition->getName();
                if (isset($bulkTransitions[$name])) {
                    continue;
                }

                $rawMeta = $dpeParcoursPublicationWorkflow->getMetadataStore()->getTransitionMetadata($transition);
                if (!array_key_exists('type', $rawMeta) || ($rawMeta['display'] ?? true) === false) {
                    continue;
                }

                $meta = array_merge($validationPublicationProcess->getMetaFromTransition($name), $rawMeta);
                $bulkTransitions[$name] = [
                    'meta' => $meta,
                ];
            }
        }

        return $this->render('publication/_liste_datatable.html.twig', [
            'table' => $table,
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'process' => $process,
            'etape' => $typePublication,
            'bulkTransitions' => $bulkTransitions,
        ]);
    }
}
