<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/ValidationComposanteController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 26/05/2025 16:32
 */

namespace App\Controller;

use App\Classes\Excel\ExcelWriter;
use App\Classes\ValidationProcess;
use App\Classes\ValidationProcessChangeRf;
use App\Classes\ValidationProcessFicheMatiere;
use App\DataTable\ValidationDpeParcoursDataTable;
use App\DataTable\ValidationFicheMatiereDataTable;
use App\Entity\Composante;
use App\Entity\CampagneCollecte;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\CampagneCollecteRepository;
use App\Service\ChangeRfTableFactory;
use App\Service\DpeParcoursTableFactory;
use App\Repository\ChangeRfRepository;
use App\Repository\ComposanteRepository;
use App\Repository\DpeParcoursRepository;
use App\Repository\FicheMatiereRepository;
use App\Utils\Tools;
use DateTime;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

#[Route('/validation/composante/', name: 'app_validation_composante_')]
class ValidationComposanteController extends BaseController
{

    private const ETAPES_SANS_ACTIONS = [
        'soumis_cfvu',
        'refuse_central',
        'refuse_definitif_cfvu',
        'valide_cfvu',
        'valide_ses',
        'soumis_central_sans_cfvu',
        'soumis_central_reserve_cfvu',
        'non_ouverture_ses',
        'non_ouverture',
    ];

    #[Route('/validation/fiche/export', name: 'app_validation_verification_fiche_export')]
    //todo: gérer la composante
    public function ficheExportVerification(
        ExcelWriter            $excelWriter,
        FicheMatiereRepository $ficheMatiereRepository,
    ): Response
    {
        $fiches[] = $ficheMatiereRepository->findByTypeValidation($this->getCampagneCollecte(), 'fiche_matiere');
        $fiches[] = $ficheMatiereRepository->findByTypeValidationNull($this->getCampagneCollecte());
        $fiches = array_merge(...$fiches);
        $excelWriter->nouveauFichier('Export Vérification');
        $excelWriter->setActiveSheetIndex(0);

        $excelWriter->writeCellXY(1, 1, 'Composante');
        $excelWriter->writeCellXY(2, 1, 'Type Diplôme');
        $excelWriter->writeCellXY(3, 1, 'Mention');
        $excelWriter->writeCellXY(4, 1, 'Parcours');
        $excelWriter->writeCellXY(5, 1, 'Fiche');
        $excelWriter->writeCellXY(6, 1, 'Responsable');

        $ligne = 2;

        foreach ($fiches as $fiche) {
            if ($fiche->getParcours() !== null && $fiche->getElementConstitutifs()->count() > 0) {

                $parcours = $fiche->getParcours();
                $formation = $parcours->getFormation();
                $composante = $formation?->getComposantePorteuse();
                $responsable = $fiche->getResponsableFicheMatiere();

                $excelWriter->writeCellXY(1, $ligne, $composante ? $composante->getLibelle() : 'Pas de composante');
                $excelWriter->writeCellXY(2, $ligne, $formation ? ($formation->getTypeDiplome()?->getLibelle() ?? 'Pas de formation') : 'Pas de formation');
                $excelWriter->writeCellXY(3, $ligne, $formation ? $formation->getDisplay() : 'Pas de formation');
                $excelWriter->writeCellXY(4, $ligne, $parcours->getLibelle());
                $excelWriter->writeCellXY(5, $ligne, $fiche->getLibelle());
                $excelWriter->writeCellXY(6, $ligne, $responsable ? $responsable->getNom() . ' ' . $responsable->getPrenom() : 'Pas de responsable');

                $ligne++;
            }
        }


        $fileName = Tools::FileName('Verif-fiche-' . (new DateTime())->format('d-m-Y-H-i'));
        return $excelWriter->genereFichier($fileName, true);
    }

    #[Route('{composante}/dpe', name: 'dpe_index')]
    #[Breadcrumb(label: 'menu.compo.validation_dpe')]
    public function composante(
        DpeParcoursRepository $dpeParcoursRepository,
        Request           $request,
        Composante        $composante,
        ValidationProcess $validationProcess,
    ): Response
    {
        $steps = $validationProcess->getProcessComposante();
        $allParcours = $dpeParcoursRepository->findByComposanteAndCampagne($composante, $this->getCampagneCollecte());
        $stats = $validationProcess->computeStatsAndKpis($allParcours);

        return $this->render('validation/dpe.html.twig', [
            'composante' => $composante,
            'steps' => $steps,
            'statistiques' => $stats['statistiques'],
            'kpis' => $stats['kpis'],
            'stepFlows' => $validationProcess->getStepFlows(true),
        ]);
    }

    #[Route('{composante}/pilotage', name: 'pilotage')]
    #[Route('{composante}/pilotage/{campagneCollecte}', name: 'pilotage_campagne')]
    #[Breadcrumb(label: 'menu.compo.pilotage_visuel')]
    public function pilotage(
        Composante                 $composante,
        DpeParcoursRepository      $dpeParcoursRepository,
        CampagneCollecteRepository $campagneCollecteRepository,
        ChartBuilderInterface      $chartBuilder,
        ?CampagneCollecte          $campagneCollecte = null,
    ): Response
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            $this->denyAccessUnlessGranted('SHOW', [
                'route' => 'app_composante',
                'subject' => $composante,
            ]);
        }

        $campagne = $campagneCollecte ?? $this->getCampagneCollecte();
        $stats = $dpeParcoursRepository->getPilotageStatsByComposanteAndCampagne($composante, $campagne);

        $chartRepartition = $chartBuilder->createChart(Chart::TYPE_DOUGHNUT);
        $chartRepartition->setData([
            'labels' => ['Parcours ouverts', 'Parcours validés', 'Parcours non ouverts', 'Autres statuts'],
            'datasets' => [[
                'label' => 'Repartition des parcours',
                'backgroundColor' => ['#3B82F6', '#10B981', '#EF4444', '#94A3B8'],
                'data' => [
                    $stats['nbParcoursOuverts'],
                    $stats['nbParcoursValides'],
                    $stats['nbParcoursNonOuverts'],
                    $stats['nbParcoursAutres'],
                ],
            ]],
        ]);

        $workflowLabels = array_keys($stats['workflowCounts']);
        $workflowData = array_values($stats['workflowCounts']);
        if (count($workflowLabels) === 0) {
            $workflowLabels = ['Aucune donnee'];
            $workflowData = [0];
        }

        $chartWorkflow = $chartBuilder->createChart(Chart::TYPE_BAR);
        $chartWorkflow->setData([
            'labels' => $workflowLabels,
            'datasets' => [[
                'label' => 'Parcours par etape workflow',
                'backgroundColor' => '#6366F1',
                'data' => $workflowData,
            ]],
        ]);

        $chartWorkflow->setOptions([
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => ['display' => false],
            ],
        ]);

        return $this->render('validation-composante/pilotage.html.twig', [
            'composante' => $composante,
            'campagne' => $campagne,
            'campagnes' => $campagneCollecteRepository->findBy([], ['annee' => 'DESC']),
            'stats' => $stats,
            'chartRepartition' => $chartRepartition,
            'chartWorkflow' => $chartWorkflow,
        ]);
    }

    #[Route('{composante}/change-rf', name: 'change_rf_index')]
    #[Breadcrumb(label: 'menu.compo.validation_change_rf')]
    public function changeRf(
        Request                   $request,
        Composante                $composante,
        ChangeRfRepository        $changeRfRepository,
        ValidationProcessChangeRf $validationProcessChangeRf,
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation');

        $statistiques = [];
        $fiches = $changeRfRepository->findByComposanteAndCampagneForStats($composante, $this->getCampagneCollecte());
        foreach ($fiches as $fiche) {
            $keys = array_keys($fiche['etat'] ?? []);
            $etat = $keys[0] ?? null;
            $statistiques[$etat] = (int)($fiche['nb'] ?? 0);
        }

        return $this->render('validation/change_rf.html.twig', [
            'composante' => $composante,
            'steps' => $validationProcessChangeRf->getProcessComposante(),
            'typeValidation' => $typeValidation,
            'statistiques' => $statistiques,
        ]);
    }

    #[Route('{composante}/fiche-matiere', name: 'fiche_index')]
    #[Breadcrumb(label: 'menu.compo.validation_ec')]
    public function ficheMatiere(
        Request                       $request,
        Composante                    $composante,
        FicheMatiereRepository        $ficheMatiereRepository,
        ValidationProcessFicheMatiere $validationProcessFicheMatiere,
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation');

        $fiches = $ficheMatiereRepository->findByComposanteAndCampagneForStats($composante, $this->getCampagneCollecte());
        $stats = $validationProcessFicheMatiere->computeStatsAndKpis($fiches);

        return $this->render('validation/fiche_matiere.html.twig', [
            'composante' => $composante,
            'steps' => $validationProcessFicheMatiere->getProcessComposante(),
            'typeValidation' => $typeValidation,
            'statistiques' => $stats['statistiques'],
            'kpis' => $stats['kpis'],
            'stepFlows' => $validationProcessFicheMatiere->getStepFlows(),
        ]);
    }

    #[Route('{composante}/dpe/liste', name: 'dpe_liste')]
    public function dpeListe(
        ValidationProcess              $validationProcess,
        DpeParcoursRepository          $dpeParcoursRepository,
        DpeParcoursTableFactory        $tableFactory,
        ValidationDpeParcoursDataTable $validationDataTable,
        Composante                     $composante,
        Request                        $request
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation', $request->query->get('value'));
        $campagneCollecte = $this->getCampagneCollecte();

        if (!is_string($typeValidation) || $typeValidation === '') {
            return $this->render('validation/_liste_datatable.html.twig', [
                'table' => null,
                'nbFormations' => 0,
                'nbParcours' => 0,
                'etape' => null,
                'process' => null,
                'hideLotButtons' => true,
                'bulkTransitions' => [],
                'campagne' => $campagneCollecte,
            ]);
        }

        $process = $validationProcess->getEtape($typeValidation);

        $allparcours = $dpeParcoursRepository->findByComposanteAndCampagneAndTypeValidation($composante, $campagneCollecte, $typeValidation);

        $nbParcours = count($allparcours);

        $tFormations = [];
        foreach ($allparcours as $parcours) {
            $tFormations[] = $parcours->getParcours()?->getFormation()?->getId();
        }

        $hideLotButtons = !$this->isGranted('ROLE_ADMIN') && in_array($typeValidation, self::ETAPES_SANS_ACTIONS, true);

        // valeurs uniques dans tFormations
        $nbFormations = count(array_unique($tFormations));

        $request->query->set('composante', (string)$composante->getId());
        $bulkTransitions = $hideLotButtons
            ? []
            : $tableFactory->collectBulkTransitions($allparcours, $campagneCollecte);

        return $this->render('validation/_liste_datatable.html.twig', [
            'table' => $validationDataTable,
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'process' => $process,
            'etape' => $typeValidation,
            'oneParcours' => $allparcours[0] ?? null,
            'hideLotButtons' => $hideLotButtons,
            'bulkTransitions' => $bulkTransitions,
            'campagne' => $campagneCollecte,
        ]);
    }

    #[Route('{composante}/change-rf/liste', name: 'change_rf_liste')]
    public function changeRfListe(
        ChangeRfRepository   $changeRfRepository,
        ChangeRfTableFactory $tableFactory,
        Composante           $composante,
        Request              $request
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation', $request->query->get('value'));
        if (!is_string($typeValidation) || $typeValidation === '') {
            return $this->render('validation/_listeChangeRf.html.twig', [
                'table' => null,
                'nbDemandes' => 0,
                'etape' => null,
                'oneDemande' => null,
            ]);
        }

        $campagne = $this->getCampagneCollecte();
        $demandes = $changeRfRepository->findByComposanteTypeValidation($composante, $campagne, $typeValidation);

        return $this->render('validation/_listeChangeRf.html.twig', [
            'table' => $tableFactory->create($campagne, $typeValidation, $composante),
            'nbDemandes' => count($demandes),
            'etape' => $typeValidation,
            'oneDemande' => $demandes[0] ?? null,
        ]);
    }

    #[Route('{composante}/fiche-matiere/liste', name: 'fiche_liste')]
    public function ficheListe(
        ValidationProcessFicheMatiere   $validationProcessFicheMatiere,
        FicheMatiereRepository          $ficheMatiereRepository,
        ValidationFicheMatiereDataTable $validationFicheDataTable,
        Request                         $request,
        Composante                      $composante,
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation', $request->query->get('value'));
        if (!is_string($typeValidation) || $typeValidation === '') {
            return $this->render('validation/_liste_fiches_datatable.html.twig', [
                'table' => null,
                'process' => null,
                'etape' => null,
                'oneFiche' => null,
                'hideLotButtons' => true,
            ]);
        }

        $process = $validationProcessFicheMatiere->getEtape($typeValidation);
        $fiches = $ficheMatiereRepository->findByComposanteTypeValidation($composante, $this->getCampagneCollecte(), $typeValidation);
        $request->query->set('composante', (string)$composante->getId());

        $hideLotButtons = !$this->isGranted('ROLE_ADMIN') && $typeValidation !== 'en_cours_redaction';

        return $this->render('validation/_liste_fiches_datatable.html.twig', [
            'table' => $validationFicheDataTable,
            'process' => $process,
            'etape' => $typeValidation,
            'oneFiche' => $fiches[0] ?? null,
            'hideLotButtons' => $hideLotButtons,
        ]);
    }
}
