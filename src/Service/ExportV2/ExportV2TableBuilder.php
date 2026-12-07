<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\Parcours;
use App\Entity\User;
use App\Enums\EtatDpeEnum;
use App\Referentiel\ReferentielManager;
use App\Repository\CampagneCollecteRepository;
use App\Repository\ComposanteRepository;
use App\Repository\HistoriqueFormationRepository;
use App\Repository\HistoriqueParcoursRepository;
use App\Repository\TypeDiplomeRepository;
use App\Repository\VolumeHoraireParcoursRepository;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\Dto\ExportV2Table;

final readonly class ExportV2TableBuilder
{
    public const DEFAULT_PREVIEW_LIMIT = 100;

    public function __construct(
        private ExportV2PresetRegistry          $presetRegistry,
        private ExportV2ColumnCatalog           $columnCatalog,
        private ExportV2QueryService            $queryService,
        private ExportV2BaseRowBuilder          $baseRowBuilder,
        private HistoriqueParcoursRepository    $historiqueParcoursRepository,
        private HistoriqueFormationRepository   $historiqueFormationRepository,
        private VolumeHoraireParcoursRepository $volumeHoraireParcoursRepository,
        private CampagneCollecteRepository      $campagneCollecteRepository,
        private ComposanteRepository            $composanteRepository,
        private TypeDiplomeRepository           $typeDiplomeRepository,
        private ReferentielManager              $referentielManager,
    )
    {
    }

    public function buildPreviewTable(
        CampagneCollecte $campagneCollecte,
        ExportV2Filter   $filter,
        int              $limit = self::DEFAULT_PREVIEW_LIMIT,
        ?User            $user = null,
        bool        $isGlobalManager = false,
        ?Composante $lockedComposante = null,
    ): ExportV2Table
    {
        return $this->buildTable($campagneCollecte, $filter, max(1, $limit), $user, $isGlobalManager, $lockedComposante);
    }

    private function buildTable(
        CampagneCollecte $campagneCollecte,
        ExportV2Filter   $filter,
        ?int             $limit,
        ?User            $user,
        bool        $isGlobalManager,
        ?Composante $lockedComposante = null,
    ): ExportV2Table
    {
        $preset = $this->presetRegistry->getPreset($filter->preset, $user, $isGlobalManager, $lockedComposante);
        $subtitle = $this->buildSubtitle($filter, $limit === null);

        if ($preset->isDetail()) {
            $dataset = $this->presetRegistry->getDetailDataset($preset->code);
            if ($dataset === null) {
                return new ExportV2Table(
                    title: $preset->label,
                    subtitle: $subtitle,
                    sheetTitle: 'Export V2',
                    filenamePrefix: 'export-v2',
                    columns: $this->baseRowBuilder->getBaseColumns(),
                    rows: [],
                    totalRows: 0,
                    truncated: false,
                    previewLimit: $limit ?? self::DEFAULT_PREVIEW_LIMIT,
                    selectableRows: false,
                );
            }

            $result = $dataset->buildRows($campagneCollecte, $filter, $limit);
            $total = $result['total'];

            return new ExportV2Table(
                title: $dataset->getLabel(),
                subtitle: $subtitle,
                sheetTitle: $this->sanitizeSheetTitle($dataset->getSheetTitle()),
                filenamePrefix: $dataset->getFilenamePrefix(),
                columns: $dataset->getColumns(),
                rows: $result['rows'],
                totalRows: $total,
                truncated: $limit !== null && $total > $limit,
                previewLimit: $limit ?? self::DEFAULT_PREVIEW_LIMIT,
                selectableRows: false,
            );
        }

        $columnKeys = $this->presetRegistry->resolveColumnKeys($filter, $user, $isGlobalManager, $lockedComposante);
        $dpeParcoursList = $this->queryService->findDpeParcours(
            $campagneCollecte,
            $filter,
            applySelectedRowFilter: $limit === null,
        );
        $total = count($dpeParcoursList);
        $sliced = $limit !== null ? array_slice($dpeParcoursList, 0, $limit) : $dpeParcoursList;

        $context = $this->buildContext($campagneCollecte, $sliced, $columnKeys);

        $columns = array_merge(
            $this->baseRowBuilder->getBaseColumns(),
            $this->columnCatalog->resolveColumns($columnKeys, $context),
        );

        $rows = [];
        $rowIds = [];
        foreach ($sliced as $dpeParcours) {
            $parcours = $dpeParcours->getParcours();
            if (!$parcours instanceof Parcours) {
                continue;
            }

            $rows[] = array_merge(
                $this->baseRowBuilder->extractBaseValues($parcours),
                $this->columnCatalog->extractValues($dpeParcours, $columnKeys, $context),
            );
            $rowIds[] = $dpeParcours->getId();
        }

        $title = $preset->code === 'custom'
            ? 'Export personnalisé de l\'offre de formation'
            : $preset->label;

        $sheetTitle = $preset->code === 'custom'
            ? 'Export personnalisé'
            : $this->sanitizeSheetTitle($preset->label);

        return new ExportV2Table(
            title: $title,
            subtitle: $subtitle,
            sheetTitle: $sheetTitle,
            filenamePrefix: 'export-v2-' . ($preset->modeleCode ?? $preset->code),
            columns: $columns,
            rows: $rows,
            totalRows: $total,
            truncated: $limit !== null && $total > $limit,
            previewLimit: $limit ?? self::DEFAULT_PREVIEW_LIMIT,
            rowIds: $rowIds,
            selectableRows: true,
        );
    }

    private function buildSubtitle(ExportV2Filter $filter, bool $isExport): string
    {
        $parts = [];

        if ($filter->composanteScope === ExportV2Filter::SCOPE_ALL) {
            $parts[] = 'Périmètre : Toutes les composantes';
        } elseif ($filter->composanteIds === []) {
            $parts[] = 'Périmètre : Aucune composante sélectionnée';
        } else {
            $composantes = $this->composanteRepository->findBy(['id' => $filter->composanteIds], ['libelle' => 'ASC']);
            $labels = array_values(array_filter(array_map(
                static fn($c): string => trim((string)($c->getLibelle() ?? '')),
                $composantes,
            )));
            $prefix = $filter->composanteScope === ExportV2Filter::SCOPE_CURRENT ? 'Composante' : 'Composantes retenues';
            $parts[] = $prefix . ' : ' . ($labels !== [] ? implode(', ', $labels) : count($filter->composanteIds) . ' sélectionnée(s)');
        }

        if ($filter->formationIds !== []) {
            $parts[] = sprintf('%d formation(s) retenue(s)', count($filter->formationIds));
        }

        if ($filter->parcoursIds !== []) {
            $parts[] = sprintf('%d parcours retenu(s)', count($filter->parcoursIds));
        }

        if ($isExport && $filter->selectedDpeIds !== []) {
            $parts[] = sprintf('%d ligne(s) cochée(s)', count($filter->selectedDpeIds));
        }

        if ($filter->typeDiplomeIds !== []) {
            $types = $this->typeDiplomeRepository->findBy(['id' => $filter->typeDiplomeIds], ['libelle' => 'ASC']);
            $labels = array_values(array_filter(array_map(
                static fn($t): string => trim((string)($t->getLibelleCourt() ?: $t->getLibelle() ?: '')),
                $types,
            )));
            if ($labels !== []) {
                $parts[] = 'Diplômes : ' . implode(', ', $labels);
            }
        }

        if ($filter->etatOuverture === 'ouvert') {
            $parts[] = 'Ouverture : Ouverts uniquement';
        } elseif ($filter->etatOuverture === 'non_ouvert') {
            $parts[] = 'Ouverture : Non ouverts uniquement';
        }

        if ($filter->etatValidation !== null) {
            $label = EtatDpeEnum::tryFrom($filter->etatValidation)?->libelle() ?? $filter->etatValidation;
            $parts[] = 'Validation : ' . $label;
        }

        if ($filter->alternanceOnly) {
            $parts[] = 'Alternance uniquement';
        }

        if ($filter->search !== null) {
            $parts[] = 'Recherche : "' . $filter->search . '"';
        }

        return implode(' | ', $parts);
    }

    private function sanitizeSheetTitle(string $title): string
    {
        $clean = str_replace([':', '\\', '/', '?', '*', '[', ']'], '-', trim($title));
        if ($clean === '') {
            return 'Export V2';
        }

        return mb_substr($clean, 0, 31);
    }

    /**
     * @param list<DpeParcours> $dpeParcoursList
     * @param list<string> $columnKeys
     */
    private function buildContext(
        CampagneCollecte $campagneCollecte,
        array            $dpeParcoursList,
        array            $columnKeys,
    ): ExportV2Context
    {
        $flags = $this->columnCatalog->getRequiredContextFlags($columnKeys);

        $parcoursIds = [];
        $formationIds = [];
        foreach ($dpeParcoursList as $dpeParcours) {
            $parcours = $dpeParcours->getParcours();
            if ($parcours?->getId() !== null) {
                $parcoursIds[] = $parcours->getId();
            }
            $formation = $parcours?->getFormation();
            if ($formation?->getId() !== null) {
                $formationIds[] = $formation->getId();
            }
        }

        $historiquesParcours = [];
        $formationsWithPv = [];
        if ($flags['historique'] && $parcoursIds !== []) {
            $historiquesParcours = $this->historiqueParcoursRepository->findLatestStepsIndexedByParcours(
                $parcoursIds,
                ['conseil', 'soumis_conseil', 'cfvu', 'soumis_cfvu'],
            );
            $formationsWithPv = $this->historiqueFormationRepository->findFormationsWithPvConseil($formationIds);
        }

        $campagnePrecedente = null;
        $volumesCourants = [];
        $volumesPrecedents = [];
        if ($flags['volumes']) {
            $annee = $campagneCollecte->getAnnee();
            if ($annee !== null) {
                $campagnePrecedente = $this->campagneCollecteRepository->findOneBy(['annee' => $annee - 1]);
            }
            $volumesCourants = $this->volumeHoraireParcoursRepository->findIndexedByParcoursForCampagne($campagneCollecte);
            $volumesPrecedents = $this->volumeHoraireParcoursRepository->findIndexedByParcoursForPreviousCampagne($campagneCollecte);
        }

        $regimesLabels = $flags['regimes']
            ? $this->referentielManager->choices('regime_inscription')
            : [];

        $modalitesLabels = $flags['modalites']
            ? $this->referentielManager->choices('modalite_enseignement')
            : [];

        $niveauxLabels = $flags['niveaux']
            ? $this->referentielManager->choices('niveau_formation')
            : [];

        return new ExportV2Context(
            campagneCollecte: $campagneCollecte,
            campagnePrecedente: $campagnePrecedente,
            historiquesParcours: $historiquesParcours,
            formationsWithPv: $formationsWithPv,
            volumesCourants: $volumesCourants,
            volumesPrecedents: $volumesPrecedents,
            regimesLabels: $regimesLabels,
            modalitesLabels: $modalitesLabels,
            niveauxLabels: $niveauxLabels,
        );
    }

    public function buildExportTable(
        CampagneCollecte $campagneCollecte,
        ExportV2Filter   $filter,
        ?User            $user = null,
        bool        $isGlobalManager = false,
        ?Composante $lockedComposante = null,
    ): ExportV2Table
    {
        return $this->buildTable($campagneCollecte, $filter, null, $user, $isGlobalManager, $lockedComposante);
    }
}
