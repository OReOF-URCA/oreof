<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/ValidationAdminController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/09/2025 20:58
 */

namespace App\Controller;

use App\Classes\Excel\ExcelWriter;
use App\Classes\ValidationProcess;
use App\Classes\ValidationProcessChangeRf;
use App\Classes\ValidationProcessFicheMatiere;
use App\DataTable\ValidationDpeParcoursDataTable;
use App\DataTable\ValidationFicheMatiereDataTable;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\ChangeRfRepository;
use App\Repository\ComposanteRepository;
use App\Repository\DpeParcoursRepository;
use App\Repository\FicheMatiereRepository;
use App\Service\ChangeRfTableFactory;
use App\Service\DpeParcoursTableFactory;
use App\Utils\Tools;
use DateTime;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/validation/administration/', name: 'app_validation_')]
#[IsGranted('ROLE_ADMIN')]
class ValidationAdminController extends BaseController
{
    #[Route('/validation/fiche/export', name: 'verification_fiche_export')]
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

    #[Route('dpe', name: 'dpe_index')]
    #[Breadcrumb(label: 'menu.validation.dpe')]
    public function dpe(
        DpeParcoursRepository $dpeParcoursRepository,
        ComposanteRepository  $composanteRepository,
        ValidationProcess     $validationProcess,
    ): Response
    {
        $steps = $validationProcess->getProcessAll();
        $allParcours = $dpeParcoursRepository->findByCampagneCollecte($this->getCampagneCollecte(), null, null);
        $stats = $validationProcess->computeStatsAndKpis($allParcours);

        return $this->render('validation/dpe.html.twig', [
            'composantes' => $composanteRepository->findPorteuse(),
            'steps' => $steps,
            'statistiques' => $stats['statistiques'],
            'kpis' => $stats['kpis'],
            'stepFlows' => $validationProcess->getStepFlows(true),
        ]);
    }

    #[Route('change-rf', name: 'change_rf_index')]
    #[Breadcrumb(label: 'menu.validation.change_rf')]
    public function changeRf(
        ChangeRfRepository $changeRfRepository,
        Request                   $request,
        ValidationProcessChangeRf $validationProcessChangeRf,
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation');

        $statistiques = [];

        $fiches = $changeRfRepository->findByCampagneCollecteForStats($this->getCampagneCollecte());
        foreach ($fiches as $fiche) {
            $keys = array_keys($fiche['etat'] ?? []);
            $etat = $keys[0] ?? null;
            $statistiques[$etat] = (int)($fiche['nb'] ?? 0);
        }

        return $this->render('validation/change_rf.html.twig', [
            'steps' => $validationProcessChangeRf->getProcessAll(),
            'typeValidation' => $typeValidation,
            'statistiques' => $statistiques
        ]);
    }

    #[Route('fiche-matiere', name: 'fiche_index')]
    #[Breadcrumb(label: 'menu.validation.fiche_matiere')]
    public function ficheMatiere(
        FicheMatiereRepository $ficheMatiereRepository,
        Request                       $request,
        ValidationProcessFicheMatiere $validationProcessFicheMatiere,
    ): Response
    {
        $fiches = $ficheMatiereRepository->findByCampagneCollecteForStats($this->getCampagneCollecte());
        $stats = $validationProcessFicheMatiere->computeStatsAndKpis($fiches);

        return $this->render('validation/fiche_matiere.html.twig', [
            'steps' => $validationProcessFicheMatiere->getProcessAll(),
            'statistiques' => $stats['statistiques'],
            'kpis' => $stats['kpis'],
            'stepFlows' => $validationProcessFicheMatiere->getStepFlows(),
        ]);
    }

    #[Route('dpe/liste', name: 'dpe_liste')]
    public function dpeListe(
        ComposanteRepository           $composanteRepository,
        ValidationProcess              $validationProcess,
        DpeParcoursRepository          $dpeParcoursRepository,
        DpeParcoursTableFactory        $tableFactory,
        ValidationDpeParcoursDataTable $validationDataTable,
        Request                        $request
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation', $request->query->get('value'));
        if (!is_string($typeValidation) || $typeValidation === '') {
            return $this->render('validation/_liste_datatable.html.twig', [
                'table' => null,
                'nbFormations' => 0,
                'nbParcours' => 0,
                'etape' => null,
                'process' => null,
                'hideLotButtons' => false,
                'bulkTransitions' => [],
                'campagne' => $this->getCampagneCollecte(),
            ]);
        }

        $idComposante = $request->query->get('composante', null);
        $process = $validationProcess->getEtape($typeValidation);

        if ($idComposante && $idComposante !== 'all') {
            $composante = $composanteRepository->find($idComposante);
        } else {
            $composante = null;
        }

        $campagneCollecte = $this->getCampagneCollecte();
        $allparcours = $dpeParcoursRepository->findByCampagneAndTypeValidation($campagneCollecte, $typeValidation, $composante);

        $nbParcours = count($allparcours);

        $tFormations = [];
        foreach ($allparcours as $parcours) {
            $tFormations[] = $parcours->getParcours()?->getFormation()?->getId();
        }

        // valeurs uniques dans tFormations
        $nbFormations = count(array_unique($tFormations));

        $bulkTransitions = $tableFactory->collectBulkTransitions($allparcours, $campagneCollecte);

        return $this->render('validation/_liste_datatable.html.twig', [
            'table' => $validationDataTable,
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'process' => $process,
            'etape' => $typeValidation,
            'oneParcours' => $allparcours[0] ?? null,
            'hideLotButtons' => false,
            'bulkTransitions' => $bulkTransitions,
            'campagne' => $campagneCollecte,
        ]);
    }

    #[Route('change-rf/liste', name: 'change_rf_liste')]
    public function changeRfListe(
        ComposanteRepository      $composanteRepository,
        ChangeRfRepository        $changeRfRepository,
        ChangeRfTableFactory      $tableFactory,
        Request                   $request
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

        $idComposante = $request->query->get('composante', null);
        if ($idComposante && $idComposante !== 'all') {
            $composante = $composanteRepository->find($idComposante);
        } else {
            $composante = null;
        }

        if ($composante) {
            $demandes = $changeRfRepository->findByComposanteTypeValidation(
                $composante,
                $this->getCampagneCollecte(),
                $typeValidation
            );
        } else {
            $demandes = $changeRfRepository->findByTypeValidation(
                $typeValidation,
                $this->getCampagneCollecte()
            );
        }

        $table = $tableFactory->create($this->getCampagneCollecte(), $typeValidation, $composante);

        return $this->render('validation/_listeChangeRf.html.twig', [
            'table' => $table,
            'nbDemandes' => count($demandes),
            'etape' => $typeValidation,
            'oneDemande' => $demandes[0] ?? null,
        ]);
    }

    #[Route('fiche-matiere/liste', name: 'fiche_liste')]
    public function ficheListe(
        ValidationProcessFicheMatiere   $validationProcessFicheMatiere,
        FicheMatiereRepository          $ficheMatiereRepository,
        ValidationFicheMatiereDataTable $validationFicheDataTable,
        Request                         $request,
    ): Response
    {
        $typeValidation = $request->query->get('typeValidation', $request->query->get('value'));
        if (!is_string($typeValidation) || $typeValidation === '') {
            return $this->render('validation/_liste_fiches_datatable.html.twig', [
                'table' => null,
                'process' => null,
                'etape' => null,
                'oneFiche' => null,
                'hideLotButtons' => false,
            ]);
        }

        $process = $validationProcessFicheMatiere->getEtape($typeValidation);
        $campagneCollecte = $this->getCampagneCollecte();
        $fiches = $ficheMatiereRepository->findByTypeValidation($campagneCollecte, $typeValidation);
        if ($fiches === []) {
            $fiches = $ficheMatiereRepository->findByTypeValidationHorsDiplome($campagneCollecte, $typeValidation);
        }

        return $this->render('validation/_liste_fiches_datatable.html.twig', [
            'table' => $validationFicheDataTable,
            'process' => $process,
            'etape' => $typeValidation,
            'oneFiche' => $fiches[0] ?? null,
            'hideLotButtons' => false,
        ]);
    }
}
