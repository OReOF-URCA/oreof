<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

final readonly class ExportV2Table
{
    /**
     * @param list<ExportV2Column> $columns
     * @param list<list<string|int|float>> $rows
     * @param list<?int> $rowIds
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $sheetTitle,
        public string $filenamePrefix,
        public array  $columns,
        public array  $rows,
        public int    $totalRows,
        public bool   $truncated = false,
        public int    $previewLimit = 100,
        public array  $rowIds = [],
        public bool   $selectableRows = true,
    )
    {
    }
}
