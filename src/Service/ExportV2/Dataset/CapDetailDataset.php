<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dataset;

use App\DTO\StructureEc;
use App\DTO\StructureUe;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\Parcours;
use App\Entity\SemestreParcours;
use App\Enums\EtatDpeEnum;
use App\Repository\HistoriqueParcoursRepository;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2QueryService;
use App\TypeDiplome\TypeDiplomeResolver;

final readonly class CapDetailDataset implements ExportV2DetailDatasetInterface
{
    public function __construct(
        private ExportV2QueryService         $queryService,
        private HistoriqueParcoursRepository $historiqueParcoursRepository,
        private TypeDiplomeResolver          $typeDiplomeResolver,
    )
    {
    }

    public function getCode(): string
    {
        return 'cap';
    }

    public function getLabel(): string
    {
        return 'Export CAP (Apogée / EC)';
    }

    public function getDescription(): string
    {
        return 'Extraction détaillée par EC avec codes Apogée (diplôme, étape, VET, élément), CM/TD/TP et date CFVU.';
    }

    public function getSheetTitle(): string
    {
        return 'Export CAP';
    }

    public function getFilenamePrefix(): string
    {
        return 'export-v2-cap';
    }

    public function getColumns(): array
    {
        return [
            new ExportV2Column('cap_composante', 'Composante'),
            new ExportV2Column('cap_type_diplome', 'Type de diplôme'),
            new ExportV2Column('cap_mention', 'Mention'),
            new ExportV2Column('cap_parcours', 'Parcours'),
            new ExportV2Column('cap_code_dip', 'Code Dip.', align: 'center'),
            new ExportV2Column('cap_vdi', 'VDI', align: 'center'),
            new ExportV2Column('cap_code_etape', 'Code étape', align: 'center'),
            new ExportV2Column('cap_vet', 'VET', align: 'center'),
            new ExportV2Column('cap_fiche_ec', 'Fiche EC/matière'),
            new ExportV2Column('cap_code_element', 'Code élément', align: 'center'),
            new ExportV2Column('cap_cm', 'CM', align: 'right', type: 'number'),
            new ExportV2Column('cap_td', 'TD', align: 'right', type: 'number'),
            new ExportV2Column('cap_tp', 'TP', align: 'right', type: 'number'),
            new ExportV2Column('cap_type_apogee', 'MATI/MATM', align: 'center'),
            new ExportV2Column('cap_option', 'Option', align: 'center'),
            new ExportV2Column('cap_semestre', 'Semestre', align: 'center'),
            new ExportV2Column('cap_etat_dpe', 'État DPE'),
            new ExportV2Column('cap_date_cfvu', 'Date CFVU', align: 'center'),
            new ExportV2Column('cap_id_parcours', 'ID Parcours', align: 'right', type: 'number'),
            new ExportV2Column('cap_type_parcours', 'Type du parcours'),
        ];
    }

    public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array
    {
        $dpeParcoursList = $this->queryService->findDpeParcours($campagne, $filter);

        $parcoursIds = [];
        foreach ($dpeParcoursList as $dpeParcours) {
            $id = $dpeParcours->getParcours()?->getId();
            if ($id !== null) {
                $parcoursIds[] = $id;
            }
        }

        $historiques = $this->historiqueParcoursRepository->findLatestStepsIndexedByParcours(
            $parcoursIds,
            ['soumis_cfvu', 'cfvu'],
        );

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

            $parcoursId = $parcours->getId();
            $histoMap = $parcoursId !== null ? ($historiques[$parcoursId] ?? []) : [];
            $cfvu = $histoMap['soumis_cfvu'] ?? $histoMap['cfvu'] ?? null;
            $dateCfvu = $cfvu?->getDate()?->format('d/m/Y') ?? '-';

            $etatKey = array_key_first($dpeParcours->getEtatValidation());
            $etatDpe = $etatKey !== null
                ? (EtatDpeEnum::tryFrom((string)$etatKey)?->libelle() ?? (string)$etatKey)
                : '-';

            $base = [
                $formation->getComposantePorteuse()?->getLibelle() ?? '',
                $formation->getTypeDiplome()?->getLibelle() ?? '',
                $formation->getDisplay() ?? '',
                $parcours->isParcoursDefaut() ? 'Sans parcours' : $parcours->getDisplay(),
            ];

            foreach ($dto->semestres as $ordre => $sem) {
                $semestreLabel = 'S' . $ordre;
                foreach ($sem->ues as $ue) {
                    if ($ue->ue->getNatureUeEc()?->isChoix()) {
                        foreach ($ue->uesEnfants() as $ueEnfant) {
                            if ($ueEnfant->ue->getNatureUeEc()?->isLibre() === false) {
                                $this->collectFromUe(
                                    $ueEnfant,
                                    $sem->semestreParcours,
                                    $semestreLabel,
                                    true,
                                    $base,
                                    $etatDpe,
                                    $dateCfvu,
                                    $dpeParcours,
                                    $rows,
                                    $total,
                                    $limit,
                                );
                            }
                        }
                    } elseif ($ue->ue->getNatureUeEc()?->isLibre() === false) {
                        $this->collectFromUe(
                            $ue,
                            $sem->semestreParcours,
                            $semestreLabel,
                            false,
                            $base,
                            $etatDpe,
                            $dateCfvu,
                            $dpeParcours,
                            $rows,
                            $total,
                            $limit,
                        );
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
        string            $semestreLabel,
        bool              $option,
        array             $base,
        string            $etatDpe,
        string            $dateCfvu,
        DpeParcours       $dpeParcours,
        array             &$rows,
        int               &$total,
        ?int              $limit,
    ): void
    {
        foreach ($ue->elementConstitutifs as $ec) {
            if ($ec->elementConstitutif->getNatureUeEc()?->isChoix()) {
                foreach ($ec->elementsConstitutifsEnfants as $ecEnfant) {
                    $this->appendEcRow(
                        $ecEnfant,
                        $semestreParcours,
                        $semestreLabel,
                        true,
                        $base,
                        $etatDpe,
                        $dateCfvu,
                        $dpeParcours,
                        $rows,
                        $total,
                        $limit,
                    );
                }
            } else {
                $this->appendEcRow(
                    $ec,
                    $semestreParcours,
                    $semestreLabel,
                    $option,
                    $base,
                    $etatDpe,
                    $dateCfvu,
                    $dpeParcours,
                    $rows,
                    $total,
                    $limit,
                );
            }
        }
    }

    /**
     * @param list<string> $base
     * @param list<list<string|int|float>> $rows
     */
    private function appendEcRow(
        StructureEc       $ec,
        ?SemestreParcours $semestreParcours,
        string            $semestreLabel,
        bool              $option,
        array             $base,
        string            $etatDpe,
        string            $dateCfvu,
        DpeParcours       $dpeParcours,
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

        $parcours = $dpeParcours->getParcours();
        $rows[] = [
            $base[0],
            $base[1],
            $base[2],
            $base[3],
            $semestreParcours?->getCodeApogeeDiplome() ?? '',
            $semestreParcours?->getCodeApogeeVersionDiplome() ?? '',
            $semestreParcours?->getCodeApogeeEtapeAnnee() ?? '',
            $semestreParcours?->getCodeApogeeEtapeVersion() ?? '',
            $ec->elementConstitutif->getFicheMatiere()?->getLibelle() ?? '-',
            $ec->elementConstitutif->displayCodeApogee() ?? '',
            $ec->heuresEctsEc->cmPres,
            $ec->heuresEctsEc->tdPres,
            $ec->heuresEctsEc->tpPres,
            $ec->elementConstitutif->getFicheMatiere()?->getTypeApogee() ?? '-',
            $option ? 'Choix/option' : 'Obligatoire',
            $semestreLabel,
            $etatDpe,
            $dateCfvu,
            $parcours?->getId() ?? '',
            $parcours?->getTypeParcours()?->libelle() ?? '',
        ];
    }
}
