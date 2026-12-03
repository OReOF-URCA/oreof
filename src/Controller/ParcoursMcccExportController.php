<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/ParcoursMcccExportController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 25/05/2023 14:33
 */

namespace App\Controller;

use App\Classes\GetDateConseilComposante;
use App\Classes\GetDpeParcours;
use App\Classes\GetHistorique;
use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

class ParcoursMcccExportController extends BaseController
{

    #[Route('/parcours/mccc/export/{parcours}.{_format}', name: 'app_parcours_mccc_export')]
    public function exportMcccXlsx(
        GetDateConseilComposante $getDateConseilComposante,
        GetHistorique $getHistorique,
        Parcours $parcours,
        EntityManagerInterface $entityManager,
        string                 $_format = 'xlsx'
    ): StreamedResponse|Response
    {

        if($_format === "pdf"){
            return $this->getCfvuMcccExportFromFile($entityManager, $parcours, 'simplifie');
        }

        $formation = $parcours->getFormation();

        if (null === $formation) {
            throw new Exception('Pas de formation.');
        }

        $typeDiplome = $this->typeDiplomeResolver->fromTypeDiplome($formation->getTypeDiplome());

        $dpe = GetDpeParcours::getFromParcours($parcours);

        $cfvu = null;
        $conseil = null;
        if ($dpe !== null) {
            $cfvu = $getHistorique->getHistoriqueParcoursLastStep($dpe, 'soumis_cfvu');
            //$conseil = $getHistorique->getHistoriqueParcoursLastStep($dpe, 'soumis_conseil');
            $conseil = $getDateConseilComposante->getDateConseilComposante($dpe);
        }

        return match ($_format) {
            'xlsx' => $typeDiplome->exportExcelMccc(
                $this->getCampagneCollecte(),
                $parcours,
                $cfvu?->getDate() ?? null,
                $conseil
            ),
            'pdf' => $typeDiplome->exportPdfMccc(
                $this->getCampagneCollecte(),
                $parcours,
                $cfvu?->getDate() ?? null,
                $conseil
            ),
            default => throw new Exception('Format non géré'),
        };
    }

    #[Route('/parcours/mccc/export-version/{parcours}.{_format}', name: 'app_parcours_mccc_export_versionning')]
    public function exportMcccVersionXlsx(
        GetDateConseilComposante $getDateConseilComposante,
        Parcours $parcours,
        string $_format = 'xlsx'
    ): StreamedResponse|Response
    {
        $formation = $parcours->getFormation();

        if (null === $formation) {
            throw new Exception('Pas de formation.');
        }

        $typeDiplome = $this->typeDiplomeResolver->fromTypeDiplome($formation->getTypeDiplome());

        //date conseil
        $dpe = GetDpeParcours::getFromParcours($parcours);
        $dateConseil = null;
        if ($dpe !== null) {
            //$dateConseil = $getHistorique->getHistoriqueParcoursLastStep($dpe, 'soumis_conseil');
            $dateConseil = $getDateConseilComposante->getDateConseilComposante($dpe);
        }

        return match ($_format) {
            'xlsx' => $typeDiplome->exportExcelVersionMccc(
                $this->getCampagneCollecte(),
                $parcours,
                null,
                $dateConseil
            ),
            'pdf' => $typeDiplome->exportPdfMccc(
                $this->getCampagneCollecte(),
                $parcours,
                null,
                $dateConseil
            ),
            default => throw new Exception('Format non géré'),
        };
    }

    #[Route('/parcours/mccc/export-light/{parcours}.{_format}', name: 'app_parcours_mccc_export_light')]
    public function exportMcccLightXlsx(
        GetDateConseilComposante $getDateConseilComposante,
        GetHistorique $getHistorique,
        Parcours $parcours,
        string $_format = 'xlsx'
    ): StreamedResponse|Response
    {
        $formation = $parcours->getFormation();

        if (null === $formation) {
            throw new Exception('Pas de formation.');
        }

        $typeDiplome = $this->typeDiplomeResolver->fromTypeDiplome($formation->getTypeDiplome());
        $dpe = GetDpeParcours::getFromParcours($parcours);
        $cfvu = null;
        $conseil = null;
        if ($dpe !== null) {
            $cfvu = $getHistorique->getHistoriqueParcoursLastStep($dpe, 'soumis_cfvu');
            $conseil = $getDateConseilComposante->getDateConseilComposante($dpe);
        }

        return match ($_format) {
            'xlsx' => $typeDiplome->exportExcelMccc(
                $this->getCampagneCollecte(),
                $parcours,
                $cfvu?->getDate() ?? null,
                $conseil ?? null,
                false
            ),
            'pdf' => $typeDiplome->exportPdfMccc(
                $this->getCampagneCollecte(),
                $parcours,
                $cfvu?->getDate() ?? null,
                $conseil ?? null,
                false
            ),
            default => throw new Exception('Format non géré'),
        };
    }

    #[Route('/parcours/mccc/export/cfvu_valid/{parcours}/{format}', name: 'app_parcours_mccc_export_cfvu_valid')]
    public function getCfvuMcccExportFromFile(
        EntityManagerInterface $entityManager,
        Parcours $parcours,
        string                 $format = 'complet'
    ): Response
    {

        $dpeArray = $entityManager->getRepository(CampagneCollecte::class)->findBy([], ["id" => "ASC"]);
        $dpeArray = array_map(fn($dpe) => $dpe->getAnnee(), $dpeArray);


        if(in_array($format, ['complet', 'simplifie']) === false){
            throw $this->createNotFoundException('File Type is invalid');
        }

        $notFoundResponse = $this->render('pdf/mcccPdfNotAvailable.html.twig');
        
        // TODO
        // Modifier le try/catch pour ne pas avoir à modifier le code tous les ans
        //
        // On essaie la première année
        try {
            $pdf = file_get_contents(
                $this->getFileName($parcours, 2, $format, $dpeArray)
            );
            // Sinon, on essaie avec la deuxième
            if($pdf === false){
                $pdf = file_get_contents(
                    $this->getFileName($parcours, 3, $format, $dpeArray)
                );
            }
        } catch (Exception $e) {
            // S'il n'y a pas de correspondance, on émet un message d'erreur
            //throw $this->createNotFoundException("Le fichier demandé n'a pas été trouvé");
            return $notFoundResponse;
        }
        if ($pdf === false) {
            //throw $this->createNotFoundException("Le fichier demandé n'a pas été trouvé");
            return $notFoundResponse;
        }

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @param array<int, string|int> $dpeArray
     */
    private function getFileName(Parcours $parcours, int $campagneId, string $format, array $dpeArray): string
    {
        $fileYear = $dpeArray[$campagneId - 1];

        $fileName = $format === 'simplifie'
            ? "MCCC-Parcours-{$parcours->getId()}-{$fileYear}-simplifie.pdf"
            : "MCCC-Parcours-{$parcours->getId()}-{$fileYear}.pdf";

        return __DIR__ . "/../../public/mccc-export/{$fileName}";
    }
}
