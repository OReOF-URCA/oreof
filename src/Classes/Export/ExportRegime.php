<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/Export/ExportSynthese.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 11/11/2023 13:07
 */

namespace App\Classes\Export;

use App\Classes\Excel\ExcelWriter;
use App\Classes\GetDpeParcours;
use App\Classes\GetHistorique;
use App\Entity\CampagneCollecte;
use App\Enums\RegimeInscriptionEnum;
use App\Referentiel\ReferentielManager;
use App\Enums\TypeParcoursEnum;
use App\Repository\FormationRepository;
use App\Service\ProjectDirProvider;
use App\Utils\Tools;
use DateTime;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;

class ExportRegime implements ExportInterface
{
    private string $fileName;
    private string $dir;

    public function __construct(
        protected GetHistorique       $getHistorique,
        protected ExcelWriter         $excelWriter,
        ProjectDirProvider            $projectDirProvider,
        protected FormationRepository $formationRepository,
        private readonly ReferentielManager $referentiels,
    ) {
        $this->dir = $projectDirProvider->getProjectDir() . '/public/temp/';
    }

    private function prepareExport(
        CampagneCollecte $anneeUniversitaire,
    ): void {
        $formations = $this->formationRepository->findBySearch('', $anneeUniversitaire);
        $this->excelWriter->nouveauFichier('Export Régimes');
        $this->excelWriter->setActiveSheetIndex(0);

        $this->excelWriter->writeCellXY(1, 1, 'Composante');
        $this->excelWriter->writeCellXY(2, 1, 'Type Diplôme');
        $this->excelWriter->writeCellXY(3, 1, 'Mention');
        $this->excelWriter->writeCellXY(4, 1, 'Parcours');
        $this->excelWriter->writeCellXY(5, 1, 'Lieu de formation');
        $this->excelWriter->writeCellXY(6, 1, 'Resp. Mention');
        $this->excelWriter->writeCellXY(7, 1, 'Resp. Mention Mail');
        $this->excelWriter->writeCellXY(8, 1, 'Resp. Mention Login');
        $this->excelWriter->writeCellXY(9, 1, 'Co. Resp. Mention');
        $this->excelWriter->writeCellXY(10, 1, 'Co. Resp. Mention Mail');
        $this->excelWriter->writeCellXY(11, 1, 'Co. Resp. Mention Login');
        $this->excelWriter->writeCellXY(12, 1, 'Resp. Parcours');
        $this->excelWriter->writeCellXY(13, 1, 'Resp. Parcours Mail');
        $this->excelWriter->writeCellXY(14, 1, 'Resp. Parcours Login');
        $this->excelWriter->writeCellXY(15, 1, 'Co. Resp. Parcours');
        $this->excelWriter->writeCellXY(16, 1, 'Co. Resp. Parcours Mail');
        $this->excelWriter->writeCellXY(17, 1, 'Co. Resp. Parcours Login');
        $this->excelWriter->writeCellXY(18, 1, 'RNCP');
        $this->excelWriter->writeCellXY(19, 1, 'Validation CFVU');
        $regimes = [];
        foreach (RegimeInscriptionEnum::cases() as $case) {
            $regimes[$case->value] = $this->referentiels->label('regime_inscription', $case->value) ?? $case->value;
        }
        foreach ($this->referentiels->choices('regime_inscription') as $key => $label) {
            $regimes[$key] ??= $label;
        }
        $i = 0;
        foreach ($regimes as $label) {
            $this->excelWriter->writeCellXY(20 + $i, 1, $label);
            $i++;
        }
        $this->excelWriter->writeCellXY(24, 1, 'Identifiant');
        $this->excelWriter->writeCellXY(25, 1, 'Type du Parcours');

        $ligne = 2;
        foreach ($formations as $formation) {
            foreach ($formation->getParcours() as $parcours) {
                $this->excelWriter->writeCellXY(1, $ligne, $formation->getComposantePorteuse()?->getLibelle());
                $this->excelWriter->writeCellXY(2, $ligne, $formation->getTypeDiplome()?->getLibelle());
                $this->excelWriter->writeCellXY(3, $ligne, $formation->getDisplay());
                if ($formation->isHasParcours()) {
                    $this->excelWriter->writeCellXY(4, $ligne, $parcours->getLibelle());
                    $this->excelWriter->writeCellXY(5, $ligne, ($parcours->getLocalisation() ?? $parcours->getVille())?->getLibelle());
                } else {
                    $this->excelWriter->writeCellXY(4, $ligne, 'Pas de parcours');
                    $texte = '';
                    foreach ($formation->getLocalisationMention() as $localisation) {
                        $texte .= $localisation->getLibelle() . ', ';
                    }
                    $this->excelWriter->writeCellXY(5, $ligne, substr($texte, 0, -2));
                }
                $dpeParcours = GetDpeParcours::getFromParcours($parcours);
                $this->excelWriter->writeCellXY(6, $ligne, $formation->getResponsableMention()?->getDisplay());
                $this->excelWriter->writeCellXY(7, $ligne, $formation->getResponsableMention()?->getEmail());
                $this->excelWriter->writeCellXY(8, $ligne, $formation->getResponsableMention()?->getUsername());
                $this->excelWriter->writeCellXY(9, $ligne, $formation->getCoResponsable()?->getDisplay());
                $this->excelWriter->writeCellXY(10, $ligne, $formation->getCoResponsable()?->getEmail());
                $this->excelWriter->writeCellXY(11, $ligne, $formation->getCoResponsable()?->getUsername());
                $this->excelWriter->writeCellXY(12, $ligne, $parcours->getRespParcours()?->getDisplay());
                $this->excelWriter->writeCellXY(13, $ligne, $parcours->getRespParcours()?->getEmail());
                $this->excelWriter->writeCellXY(14, $ligne, $parcours->getRespParcours()?->getUsername());
                $this->excelWriter->writeCellXY(15, $ligne, $parcours->getCoResponsable()?->getDisplay());
                $this->excelWriter->writeCellXY(16, $ligne, $parcours->getCoResponsable()?->getEmail());
                $this->excelWriter->writeCellXY(17, $ligne, $parcours->getCoResponsable()?->getUsername());
                $this->excelWriter->writeCellXY(18, $ligne, $formation->getCodeRNCP());
                $this->excelWriter->writeCellXY(19, $ligne, $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'cfvu')?->getDate()?->format('d/m/Y') ?? 'Non validé');
                $i = 0;
                foreach (array_keys($regimes) as $regimeKey) {
                    if (in_array($regimeKey, $parcours->getRegimeInscriptionValues(), true)) {
                        $this->excelWriter->writeCellXY(20 + $i, $ligne, 'X', [
                            'style' => 'HORIZONTAL_CENTER'
                        ]);
                    }
                    $i++;
                }
                $this->excelWriter->writeCellXY(24, $ligne, $parcours->getId());
                if($parcours->getTypeParcours() !== TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE) {
                    $this->excelWriter->writeCellXY(25, $ligne, $parcours->getTypeParcours()->libelle());
                }

                $this->excelWriter->getColumnsAutoSize('A', 'Z');
                $ligne++;
            }
        }

        $this->fileName = Tools::FileName('OF - REGIME - ' . (new DateTime())->format('d-m-Y-H-i'), 30);
    }

    public function export(CampagneCollecte $anneeUniversitaire): StreamedResponse
    {
        $this->prepareExport($anneeUniversitaire);
        return $this->excelWriter->genereFichier($this->fileName, official: false);
    }

    public function exportLink(CampagneCollecte $campagneCollecte): string
    {
        $this->prepareExport($campagneCollecte);
        $this->excelWriter->saveFichier($this->fileName, $this->dir . 'zip/', official: false);
        return $this->fileName . '.xlsx';
    }
}
