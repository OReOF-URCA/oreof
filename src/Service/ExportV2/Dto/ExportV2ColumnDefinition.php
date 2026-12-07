<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

final readonly class ExportV2ColumnDefinition
{
    /**
     * @param 'left'|'center'|'right' $align
     * @param 'string'|'number' $type
     * @param list<string> $requires Context keys needed: 'historique', 'volumes', 'regimes', 'modalites', 'niveaux'
     */
    public function __construct(
        public string  $key,
        public string  $label,
        public string  $entityKey,
        public string  $entityLabel,
        public string  $fieldRef,
        public string  $description = '',
        public string  $align = 'left',
        public string  $type = 'string',
        public bool    $wrap = false,
        public array   $requires = [],
        public ?string $legacyBlock = null,
    )
    {
    }

    public function toColumn(?string $overrideLabel = null): ExportV2Column
    {
        return new ExportV2Column(
            key: $this->key,
            label: $overrideLabel ?? $this->label,
            align: $this->align,
            type: $this->type,
            wrap: $this->wrap,
        );
    }
}
