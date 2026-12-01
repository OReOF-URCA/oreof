<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\ExportV2Modele;
use App\Entity\User;
use App\Repository\ExportV2ModeleRepository;
use App\Service\ExportV2\Block\ExportV2ColumnBlockInterface;
use App\Service\ExportV2\Dataset\ExportV2DetailDatasetInterface;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\Dto\ExportV2Preset;

final class ExportV2PresetRegistry
{
    /** @var array<string, ExportV2ColumnBlockInterface> */
    private array $columnBlocks = [];

    /** @var array<string, ExportV2DetailDatasetInterface> */
    private array $detailDatasets = [];

    /** @var array<string, ExportV2Preset> */
    private array $presets = [];

    /**
     * @param iterable<ExportV2ColumnBlockInterface> $columnBlocks
     * @param iterable<ExportV2DetailDatasetInterface> $detailDatasets
     */
    public function __construct(
        iterable                                   $columnBlocks,
        iterable                                   $detailDatasets,
        private readonly ?ExportV2ColumnCatalog    $columnCatalog = null,
        private readonly ?ExportV2ModeleRepository $modeleRepository = null,
    )
    {
        $blocks = [];
        foreach ($columnBlocks as $block) {
            $blocks[$block->getCode()] = $block;
        }
        uasort($blocks, static fn(ExportV2ColumnBlockInterface $a, ExportV2ColumnBlockInterface $b): int => $a->getPriority() <=> $b->getPriority());
        $this->columnBlocks = $blocks;

        foreach ($detailDatasets as $dataset) {
            $this->detailDatasets[$dataset->getCode()] = $dataset;
        }

        $this->initPresets();
    }

    private function initPresets(): void
    {
        $allBlockCodes = array_keys($this->columnBlocks);

        $presets = [
            new ExportV2Preset(
                code: 'synthese',
                label: 'Synthèse offre de formation',
                description: 'Vue d\'ensemble des parcours avec statut DPE, validations, responsables et identifiants.',
                defaultBlocks: ['statut_dpe', 'responsables', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['statut_dpe', 'responsables', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'cfvu',
                label: 'Tableau CFVU',
                description: 'Suivi de validation conseil / CFVU, présence du PV, remplissage et responsables.',
                defaultBlocks: ['statut_dpe', 'responsables', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['statut_dpe', 'responsables', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'seip',
                label: 'Tableau SEIP',
                description: 'Modalités d\'enseignement, stages, projets tutorés, TER/mémoires et situations professionnelles.',
                defaultBlocks: ['seip', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['seip', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'regime',
                label: 'Régimes & RNCP',
                description: 'Codes RNCP, alternance et matrice dynamique des régimes d\'inscription.',
                defaultBlocks: ['statut_dpe', 'responsables', 'regimes_rncp', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['statut_dpe', 'responsables', 'regimes_rncp', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'responsables',
                label: 'Responsables & contacts',
                description: 'Annuaire des responsables et co-responsables de mentions et de parcours.',
                defaultBlocks: ['responsables', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['responsables', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'semestres_ouverts',
                label: 'Semestres ouverts / fermés',
                description: 'État d\'ouverture des semestres S1 à S6 par parcours et validation DPE.',
                defaultBlocks: ['statut_dpe', 'responsables', 'semestres_ouverts', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['statut_dpe', 'responsables', 'semestres_ouverts', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'volume_horaire',
                label: 'Volumes horaires (N / N-1)',
                description: 'Comparaison des heures étudiant et EqTD majorées entre la campagne courante et N-1.',
                defaultBlocks: ['volumes_horaires', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['volumes_horaires', 'identifiants']),
            ),
            new ExportV2Preset(
                code: 'carif',
                label: 'CARIF / Alternance',
                description: 'Extraction dédiée aux parcours en alternance : textes descriptifs, RNCP, rythme et contacts.',
                defaultBlocks: ['regimes_rncp', 'textes_carif', 'responsables', 'identifiants'],
                defaultColumns: $this->resolveDefaultColumnsForBlocks(['regimes_rncp', 'textes_carif', 'responsables', 'identifiants']),
                defaultAlternanceOnly: true,
            ),
            new ExportV2Preset(
                code: 'complet',
                label: 'Extraction complète (parcours)',
                description: 'Toutes les colonnes disponibles sur l\'offre de formation au niveau parcours.',
                defaultBlocks: $allBlockCodes,
                defaultColumns: $this->columnCatalog?->getAllColumnKeys() ?? [],
            ),
            new ExportV2Preset(
                code: 'custom',
                label: 'Personnalisé (colonnes au choix)',
                description: 'Socle de colonnes de l\'offre complété uniquement par les champs choisis.',
                defaultBlocks: [],
                defaultColumns: [],
            ),
        ];

        foreach ($presets as $preset) {
            $this->presets[$preset->code] = $preset;
        }

        foreach ($this->detailDatasets as $dataset) {
            $this->presets[$dataset->getCode()] = new ExportV2Preset(
                code: $dataset->getCode(),
                label: $dataset->getLabel(),
                description: $dataset->getDescription(),
                granularity: ExportV2Preset::GRANULARITY_DETAIL,
            );
        }
    }

    /**
     * @param list<string> $blockCodes
     *
     * @return list<string>
     */
    private function resolveDefaultColumnsForBlocks(array $blockCodes): array
    {
        if ($this->columnCatalog === null) {
            return [];
        }

        return $this->columnCatalog->getColumnKeysForLegacyBlocks($blockCodes);
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getPresets(): array
    {
        return array_values($this->presets);
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getParcoursPresets(): array
    {
        return array_values(array_filter(
            $this->presets,
            static fn(ExportV2Preset $preset): bool => !$preset->isDetail(),
        ));
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getDetailPresets(): array
    {
        return array_values(array_filter(
            $this->presets,
            static fn(ExportV2Preset $preset): bool => $preset->isDetail(),
        ));
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getSavedModelePresets(?User $user, bool $isAdmin = false): array
    {
        if ($this->modeleRepository === null) {
            return [];
        }

        $presets = [];
        foreach ($this->modeleRepository->findVisibleForUser($user, $isAdmin) as $modele) {
            $presets[] = $this->createPresetFromModele($modele, $user, $isAdmin);
        }

        return $presets;
    }

    public function createPresetFromModele(ExportV2Modele $modele, ?User $user = null, bool $isAdmin = false): ExportV2Preset
    {
        $canManage = $isAdmin || ($user instanceof User && $modele->getAuteur()?->getId() === $user->getId());
        $description = trim((string)($modele->getDescription() ?? ''));
        if ($description === '') {
            $description = sprintf(
                'Modèle %s (%d colonne(s) configurée(s)).',
                $modele->isPartage() ? 'partagé' : 'personnel',
                count($modele->getColumnKeys()),
            );
        }

        return new ExportV2Preset(
            code: 'modele_' . $modele->getId(),
            label: $modele->getLibelle(),
            description: $description,
            granularity: ExportV2Preset::GRANULARITY_PARCOURS,
            defaultBlocks: [],
            defaultColumns: $modele->getColumnKeys(),
            defaultAlternanceOnly: $modele->isDefaultAlternanceOnly(),
            modeleId: $modele->getId(),
            isSharedModele: $modele->isPartage(),
            canManageModele: $canManage,
        );
    }

    public function resolveSavedModele(ExportV2Filter $filter, ?User $user = null, bool $isAdmin = false): ?ExportV2Modele
    {
        if ($filter->modeleId === null || $this->modeleRepository === null) {
            return null;
        }

        $modele = $this->modeleRepository->find($filter->modeleId);
        if (!$modele instanceof ExportV2Modele) {
            return null;
        }

        if ($isAdmin || $modele->isPartage()) {
            return $modele;
        }

        if ($user instanceof User && $modele->getAuteur()?->getId() === $user->getId()) {
            return $modele;
        }

        return null;
    }

    /**
     * @return list<ExportV2ColumnBlockInterface>
     */
    public function getColumnBlocks(): array
    {
        return array_values($this->columnBlocks);
    }

    /**
     * @return list<string>
     */
    public function resolveColumnKeys(ExportV2Filter $filter, ?User $user = null, bool $isAdmin = false): array
    {
        $preset = $this->getPreset($filter->preset, $user, $isAdmin);
        if ($preset->isDetail()) {
            return [];
        }

        if ($this->columnCatalog === null) {
            return [];
        }

        if ($filter->columns !== []) {
            return $this->columnCatalog->normalizeColumnKeys($filter->columns);
        }

        if ($filter->blocks !== []) {
            return $this->columnCatalog->normalizeColumnKeys(
                $this->columnCatalog->getColumnKeysForLegacyBlocks($filter->blocks),
            );
        }

        if ($preset->defaultColumns !== []) {
            return $this->columnCatalog->normalizeColumnKeys($preset->defaultColumns);
        }

        if ($preset->defaultBlocks !== []) {
            return $this->columnCatalog->normalizeColumnKeys(
                $this->columnCatalog->getColumnKeysForLegacyBlocks($preset->defaultBlocks),
            );
        }

        return [];
    }

    public function getPreset(string $code, ?User $user = null, bool $isAdmin = false): ExportV2Preset
    {
        if (str_starts_with($code, 'modele_') && $this->modeleRepository !== null) {
            $rawId = substr($code, 7);
            if (ctype_digit($rawId)) {
                $modele = $this->modeleRepository->find((int)$rawId);
                if ($modele instanceof ExportV2Modele && ($isAdmin || $modele->isPartage() || ($user instanceof User && $modele->getAuteur()?->getId() === $user->getId()))) {
                    return $this->createPresetFromModele($modele, $user, $isAdmin);
                }
            }
        }

        return $this->presets[$code] ?? $this->presets['synthese'];
    }

    /**
     * @return list<ExportV2ColumnBlockInterface>
     */
    public function getColumnBlocksForFilter(ExportV2Filter $filter): array
    {
        $blocks = [];
        foreach ($this->resolveBlockCodes($filter) as $code) {
            $blocks[] = $this->columnBlocks[$code];
        }

        return $blocks;
    }

    /**
     * @return list<string>
     */
    public function resolveBlockCodes(ExportV2Filter $filter): array
    {
        $preset = $this->getPreset($filter->preset);
        if ($preset->isDetail()) {
            return [];
        }

        $candidateCodes = $filter->blocks !== [] ? $filter->blocks : $preset->defaultBlocks;
        $validCodes = [];
        foreach ($candidateCodes as $code) {
            if (isset($this->columnBlocks[$code])) {
                $validCodes[$code] = true;
            }
        }

        $ordered = [];
        foreach (array_keys($this->columnBlocks) as $registeredCode) {
            if (isset($validCodes[$registeredCode])) {
                $ordered[] = $registeredCode;
            }
        }

        return $ordered;
    }

    public function getDetailDataset(string $code): ?ExportV2DetailDatasetInterface
    {
        return $this->detailDatasets[$code] ?? null;
    }
}
