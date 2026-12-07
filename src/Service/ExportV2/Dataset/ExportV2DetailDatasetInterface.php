<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dataset;

use App\Entity\CampagneCollecte;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Filter;

interface ExportV2DetailDatasetInterface
{
    public function getCode(): string;

    public function getLabel(): string;

    public function getDescription(): string;

    public function getSheetTitle(): string;

    public function getFilenamePrefix(): string;

    /**
     * @return list<ExportV2Column>
     */
    public function getColumns(): array;

    /**
     * @return array{rows: list<list<string|int|float>>, total: int}
     */
    public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array;
}
