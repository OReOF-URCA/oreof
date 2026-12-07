<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\Composante;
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
        $this->presets['custom'] = new ExportV2Preset(
            code: 'custom',
            label: 'Personnalisé (colonnes au choix)',
            description: 'Socle de colonnes de l\'offre complété uniquement par les champs choisis.',
            defaultBlocks: [],
            defaultColumns: [],
            visibilite: ExportV2Modele::VISIBILITE_PERSONNEL,
        );

        foreach ($this->detailDatasets as $dataset) {
            $this->presets[$dataset->getCode()] = new ExportV2Preset(
                code: $dataset->getCode(),
                label: $dataset->getLabel(),
                description: $dataset->getDescription(),
                granularity: ExportV2Preset::GRANULARITY_DETAIL,
                visibilite: ExportV2Modele::VISIBILITE_ETABLISSEMENT,
            );
        }
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getPresets(?User $user = null, bool $isGlobalManager = false, ?Composante $lockedComposante = null): array
    {
        return array_merge(
            $this->getSavedModelePresets($user, $isGlobalManager, $lockedComposante),
            array_values($this->presets),
        );
    }

    /**
     * @return list<ExportV2Preset>
     */
    public function getParcoursPresets(?User $user = null, bool $isGlobalManager = false, ?Composante $lockedComposante = null): array
    {
        $saved = $this->getSavedModelePresets($user, $isGlobalManager, $lockedComposante);
        $saved[] = $this->presets['custom'];

        return $saved;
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
    public function getSavedModelePresets(
        ?User       $user = null,
        bool        $isGlobalManager = false,
        ?Composante $lockedComposante = null,
    ): array
    {
        if ($this->modeleRepository === null) {
            return [];
        }

        $presets = [];
        foreach ($this->modeleRepository->findVisibleForContext($user, $isGlobalManager, $lockedComposante) as $modele) {
            $presets[] = $this->createPresetFromModele($modele, $user, $isGlobalManager);
        }

        return $presets;
    }

    public function createPresetFromModele(
        ExportV2Modele $modele,
        ?User          $user = null,
        bool           $isGlobalManager = false,
    ): ExportV2Preset
    {
        $canManage = $this->canManageModele($modele, $user, $isGlobalManager);
        $description = trim((string)($modele->getDescription() ?? ''));
        if ($description === '') {
            $description = sprintf(
                '%s (%d colonne(s) configurée(s)).',
                $modele->getVisibiliteLabel(),
                count($modele->getColumnKeys()),
            );
        }

        $composante = $modele->getComposante();
        $composanteLabel = $composante !== null
            ? ($composante->getSigle() ?: $composante->getLibelle())
            : null;

        return new ExportV2Preset(
            code: $modele->getId() !== null
                ? 'modele_' . $modele->getId()
                : ($modele->getCode() ?? 'custom'),
            label: $modele->getLibelle(),
            description: $description,
            granularity: ExportV2Preset::GRANULARITY_PARCOURS,
            defaultBlocks: [],
            defaultColumns: $modele->getColumnKeys(),
            defaultAlternanceOnly: $modele->isDefaultAlternanceOnly(),
            modeleId: $modele->getId(),
            isSharedModele: $modele->isPartage(),
            canManageModele: $canManage,
            visibilite: $modele->getVisibilite(),
            composanteId: $composante?->getId(),
            composanteLabel: $composanteLabel,
            modeleCode: $modele->getCode(),
        );
    }

    public function isModeleVisibleForContext(
        ExportV2Modele $modele,
        ?User          $user = null,
        bool           $isGlobalManager = false,
        ?Composante    $lockedComposante = null,
    ): bool
    {
        return match ($modele->getVisibilite()) {
            ExportV2Modele::VISIBILITE_ETABLISSEMENT => true,
            ExportV2Modele::VISIBILITE_ADMIN_SES => $isGlobalManager,
            ExportV2Modele::VISIBILITE_COMPOSANTE => $lockedComposante instanceof Composante
                ? $modele->getComposante()?->getId() === $lockedComposante->getId()
                : $isGlobalManager,
            ExportV2Modele::VISIBILITE_PERSONNEL => $user instanceof User
                && $modele->getAuteur()?->getId() === $user->getId()
                && (
                    !$lockedComposante instanceof Composante
                    || $modele->getComposante() === null
                    || $modele->getComposante()->getId() === $lockedComposante->getId()
                ),
            default => false,
        };
    }

    public function canManageModele(
        ExportV2Modele $modele,
        ?User          $user = null,
        bool           $isGlobalManager = false,
    ): bool
    {
        if ($modele->isPersonnel()) {
            if ($user instanceof User && $modele->getAuteur()?->getId() === $user->getId()) {
                return true;
            }

            return $isGlobalManager && $modele->getAuteur() === null;
        }

        if ($modele->isComposanteScoped()) {
            return $isGlobalManager
                || ($user instanceof User && $modele->getAuteur()?->getId() === $user->getId());
        }

        return $isGlobalManager;
    }

    public function resolveSavedModele(
        ExportV2Filter $filter,
        ?User          $user = null,
        bool           $isGlobalManager = false,
        ?Composante    $lockedComposante = null,
    ): ?ExportV2Modele
    {
        if ($this->modeleRepository === null) {
            return null;
        }

        $modele = null;
        if ($filter->modeleId !== null) {
            $modele = $this->modeleRepository->find($filter->modeleId);
        } elseif ($filter->preset !== '' && $filter->preset !== 'custom' && !isset($this->detailDatasets[$filter->preset])) {
            $modele = $this->modeleRepository->findOneByCode($filter->preset);
        }

        if (!$modele instanceof ExportV2Modele) {
            return null;
        }

        return $this->isModeleVisibleForContext($modele, $user, $isGlobalManager, $lockedComposante)
            ? $modele
            : null;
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
    public function resolveColumnKeys(
        ExportV2Filter $filter,
        ?User          $user = null,
        bool           $isGlobalManager = false,
        ?Composante    $lockedComposante = null,
    ): array
    {
        $preset = $this->getPreset($filter->preset, $user, $isGlobalManager, $lockedComposante);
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

    public function getPreset(
        string      $code,
        ?User       $user = null,
        bool        $isGlobalManager = false,
        ?Composante $lockedComposante = null,
    ): ExportV2Preset
    {
        if ($code === 'custom') {
            return $this->presets['custom'];
        }

        if (isset($this->presets[$code])) {
            return $this->presets[$code];
        }

        if ($this->modeleRepository !== null) {
            $modele = null;
            if (str_starts_with($code, 'modele_')) {
                $rawId = substr($code, 7);
                if (ctype_digit($rawId)) {
                    $modele = $this->modeleRepository->find((int)$rawId);
                }
            } else {
                $modele = $this->modeleRepository->findOneByCode($code);
            }

            if (
                $modele instanceof ExportV2Modele
                && $this->isModeleVisibleForContext($modele, $user, $isGlobalManager, $lockedComposante)
            ) {
                return $this->createPresetFromModele($modele, $user, $isGlobalManager);
            }

            $visible = $this->getSavedModelePresets($user, $isGlobalManager, $lockedComposante);
            if ($visible !== []) {
                return $visible[0];
            }
        }

        return $this->presets['custom'];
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
