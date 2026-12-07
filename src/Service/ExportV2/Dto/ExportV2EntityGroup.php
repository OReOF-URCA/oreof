<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

final readonly class ExportV2EntityGroup
{
    /**
     * @param list<ExportV2ColumnDefinition> $columns
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $entityName,
        public string $description,
        public array  $columns,
    )
    {
    }
}
