<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dataset;

use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2BaseRowBuilder;
use App\Service\ExportV2\ExportV2QueryService;

final readonly class EcDetailDataset implements ExportV2DetailDatasetInterface
{
    public function __construct(
        private ExportV2QueryService   $queryService,
        private ExportV2BaseRowBuilder $baseRowBuilder,
    )
    {
    }

    public function getLabel(): string
    {
        return 'Fiches EC / Type';
    }

    public function getDescription(): string
    {
        return 'Liste des éléments constitutifs rattachés aux parcours filtrés avec UE, type d\'EC et référent.';
    }

    public function getSheetTitle(): string
    {
        return 'Fiches EC';
    }

    public function getFilenamePrefix(): string
    {
        return 'export-v2-ec';
    }

    public function getColumns(): array
    {
        return array_merge($this->baseRowBuilder->getBaseColumns(), [
            new ExportV2Column('ec_semestre', 'Semestre', align: 'center'),
            new ExportV2Column('ec_num_ue', 'N° UE', align: 'center'),
            new ExportV2Column('ec_libelle_ue', 'Intitulé UE', wrap: true),
            new ExportV2Column('ec_num', 'N° EC', align: 'center'),
            new ExportV2Column('ec_libelle', 'Intitulé EC', wrap: true),
            new ExportV2Column('ec_fiche_matiere', 'Fiche EC/matière', wrap: true),
            new ExportV2Column('ec_type', 'Type EC'),
            new ExportV2Column('ec_referent', 'Référent'),
            new ExportV2Column('ec_id_parcours', 'ID Parcours', align: 'right', type: 'number'),
        ]);
    }

    public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array
    {
        $dpeParcoursList = $this->queryService->findDpeParcours($campagne, $filter);
        $ecs = $this->queryService->findElementsConstitutifsForDpeParcours($dpeParcoursList);
        $total = count($ecs);

        if ($limit !== null) {
            $ecs = array_slice($ecs, 0, $limit);
        }

        $rows = [];
        foreach ($ecs as $ec) {
            $parcours = $ec->getParcours();
            if (!$parcours instanceof Parcours) {
                continue;
            }

            $base = $this->baseRowBuilder->extractBaseValues($parcours);
            $fiche = $ec->getFicheMatiere();

            $rows[] = array_merge($base, [
                $ec->getUe()?->getSemestre()?->display() ?? '',
                $ec->getUe()?->display($parcours) ?? '',
                $ec->getUe()?->getLibelle() ?? '',
                $ec->getCode() ?? '',
                $ec->getLibelle() ?? '',
                $fiche?->getLibelle() ?? '',
                $ec->getTypeEc()?->getType()->value ?? '',
                $fiche?->getResponsableFicheMatiere()?->getDisplay() ?? 'Non défini - RP ou RF',
                $parcours->getId() ?? '',
            ]);
        }

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }

    public function getCode(): string
    {
        return 'ec';
    }
}
