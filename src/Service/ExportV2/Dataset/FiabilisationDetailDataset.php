<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dataset;

use App\DTO\StructureEc;
use App\DTO\StructureUe;
use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Entity\SemestreParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2QueryService;
use App\TypeDiplome\TypeDiplomeResolver;

final readonly class FiabilisationDetailDataset implements ExportV2DetailDatasetInterface
{
    public function __construct(
        private ExportV2QueryService $queryService,
        private TypeDiplomeResolver  $typeDiplomeResolver,
    )
    {
    }

    public function getCode(): string
    {
        return 'fiabilisation';
    }

    public function getLabel(): string
    {
        return 'Fiabilisation Apogée';
    }

    public function getDescription(): string
    {
        return 'Contrôle des codes Apogée (diplôme, étape, semestre, UE, EC), identifiant fiche, MATI/MATM et ECTS.';
    }

    public function getSheetTitle(): string
    {
        return 'Fiabilisation Apogée';
    }

    public function getFilenamePrefix(): string
    {
        return 'export-v2-fiabilisation';
    }

    public function getColumns(): array
    {
        return [
            new ExportV2Column('fiab_composante', 'Composante'),
            new ExportV2Column('fiab_type_diplome', 'Type de diplôme'),
            new ExportV2Column('fiab_mention', 'Mention'),
            new ExportV2Column('fiab_parcours', 'Parcours'),
            new ExportV2Column('fiab_code_dip', 'Code Dip.', align: 'center'),
            new ExportV2Column('fiab_vdi', 'VDI', align: 'center'),
            new ExportV2Column('fiab_code_etape', 'Code étape', align: 'center'),
            new ExportV2Column('fiab_vet', 'VET', align: 'center'),
            new ExportV2Column('fiab_semestre', 'Semestre', align: 'center'),
            new ExportV2Column('fiab_code_semestre', 'Code semestre', align: 'center'),
            new ExportV2Column('fiab_ue', 'UE'),
            new ExportV2Column('fiab_code_ue', 'Code UE', align: 'center'),
            new ExportV2Column('fiab_id_fiche', 'ID Fiche EC/matière', align: 'center'),
            new ExportV2Column('fiab_fiche_ec', 'Fiche EC/matière'),
            new ExportV2Column('fiab_code_element', 'Code élément', align: 'center'),
            new ExportV2Column('fiab_type_ec', 'Type EC'),
            new ExportV2Column('fiab_type_apogee', 'MATI/MATM', align: 'center'),
            new ExportV2Column('fiab_ects', 'ECTS', align: 'right', type: 'number'),
            new ExportV2Column('fiab_id_parcours', 'ID Parcours', align: 'right', type: 'number'),
            new ExportV2Column('fiab_type_parcours', 'Type du parcours'),
        ];
    }

    public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array
    {
        $dpeParcoursList = $this->queryService->findDpeParcours($campagne, $filter);

        $rows = [];
        $total = 0;

        foreach ($dpeParcoursList as $dpeParcours) {
            $parcours = $dpeParcours->getParcours();
            $formation = $parcours?->getFormation();
            if (!$parcours instanceof Parcours || $formation === null) {
                continue;
            }

            try {
                $dto = $this->typeDiplomeResolver->fromFormation($formation)->calcul($parcours);
            } catch (\Throwable) {
                continue;
            }

            $base = [
                $formation->getComposantePorteuse()?->getLibelle() ?? '',
                $formation->getTypeDiplome()?->getLibelle() ?? '',
                $formation->getDisplay() ?? '',
                $parcours->isParcoursDefaut() ? 'Sans parcours' : $parcours->getDisplay(),
            ];

            foreach ($dto->semestres as $sem) {
                foreach ($sem->ues as $ue) {
                    if ($ue->ue->getNatureUeEc()?->isChoix()) {
                        foreach ($ue->uesEnfants() as $ueEnfant) {
                            if ($ueEnfant->ue->getNatureUeEc()?->isLibre() === false) {
                                $this->collectFromUe($ueEnfant, $sem->semestreParcours, $parcours, $base, $rows, $total, $limit);
                            }
                        }
                    } elseif ($ue->ue->getNatureUeEc()?->isLibre() === false) {
                        $this->collectFromUe($ue, $sem->semestreParcours, $parcours, $base, $rows, $total, $limit);
                    }
                }
            }
        }

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }

    /**
     * @param list<string> $base
     * @param list<list<string|int|float>> $rows
     */
    private function collectFromUe(
        StructureUe       $ue,
        ?SemestreParcours $semestreParcours,
        Parcours          $parcours,
        array             $base,
        array             &$rows,
        int               &$total,
        ?int              $limit,
    ): void
    {
        foreach ($ue->elementConstitutifs as $ec) {
            if ($ec->elementConstitutif->getNatureUeEc()?->isChoix()) {
                $this->appendEcRow($ue, $ec, $semestreParcours, $parcours, $base, 'EC Parent', $rows, $total, $limit);
                foreach ($ec->elementsConstitutifsEnfants as $ecEnfant) {
                    $this->appendEcRow($ue, $ecEnfant, $semestreParcours, $parcours, $base, '', $rows, $total, $limit);
                }
            } else {
                $this->appendEcRow($ue, $ec, $semestreParcours, $parcours, $base, '', $rows, $total, $limit);
            }
        }
    }

    /**
     * @param list<string> $base
     * @param list<list<string|int|float>> $rows
     */
    private function appendEcRow(
        StructureUe       $ue,
        StructureEc       $ec,
        ?SemestreParcours $semestreParcours,
        Parcours          $parcours,
        array             $base,
        string            $forcedTypeEc,
        array             &$rows,
        int               &$total,
        ?int              $limit,
    ): void
    {
        if ($ec->elementConstitutif->getNatureUeEc()?->isLibre() !== false) {
            return;
        }

        ++$total;
        if ($limit !== null && count($rows) >= $limit) {
            return;
        }

        $typeEc = $forcedTypeEc !== ''
            ? $forcedTypeEc
            : ($ec->elementConstitutif->getNatureUeEc()->getLibelle() ?? 'erreur type');

        $rows[] = [
            $base[0],
            $base[1],
            $base[2],
            $base[3],
            $semestreParcours?->getCodeApogeeDiplome() ?? '',
            $semestreParcours?->getCodeApogeeVersionDiplome() ?? '',
            $semestreParcours?->getCodeApogeeEtapeAnnee() ?? '',
            $semestreParcours?->getCodeApogeeEtapeVersion() ?? '',
            $semestreParcours?->getSemestre()?->display() ?? '',
            $semestreParcours?->getSemestre()?->getCodeApogee() ?? '',
            $ue->ue->display($parcours),
            $ue->ue->getCodeApogee() ?? '',
            $ec->elementConstitutif->displayId(),
            $ec->elementConstitutif->getFicheMatiere()?->getLibelle() ?? '-',
            $ec->elementConstitutif->displayCodeApogee() ?? '',
            $typeEc,
            $ec->elementConstitutif->getFicheMatiere()?->getTypeApogee() ?? '-',
            $ec->heuresEctsEc->ects,
            $parcours->getId() ?? '',
            $parcours->getTypeParcours()?->libelle() ?? '',
        ];
    }
}
