<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

use App\Entity\ExportV2Modele;

final readonly class ExportV2Preset
{
    public const GRANULARITY_PARCOURS = 'parcours';
    public const GRANULARITY_DETAIL = 'detail';

    /**
     * @param list<string> $defaultBlocks
     * @param list<string> $defaultColumns
     */
    public function __construct(
        public string  $code,
        public string  $label,
        public string  $description,
        public string  $granularity = self::GRANULARITY_PARCOURS,
        public array   $defaultBlocks = [],
        public array   $defaultColumns = [],
        public bool    $defaultAlternanceOnly = false,
        public ?int    $modeleId = null,
        public bool    $isSharedModele = false,
        public bool    $canManageModele = false,
        public string  $visibilite = ExportV2Modele::VISIBILITE_ETABLISSEMENT,
        public ?int    $composanteId = null,
        public ?string $composanteLabel = null,
        public ?string $modeleCode = null,
    )
    {
    }

    public function isDetail(): bool
    {
        return $this->granularity === self::GRANULARITY_DETAIL;
    }

    public function isSavedModele(): bool
    {
        return $this->modeleId !== null;
    }
}
