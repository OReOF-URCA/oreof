<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

interface ExportV2ColumnBlockInterface
{
    public function getCode(): string;

    public function getLabel(): string;

    public function getDescription(): string;

    public function getPriority(): int;

    /**
     * @return list<ExportV2Column>
     */
    public function getColumns(ExportV2Context $context): array;

    /**
     * @return list<string|int|float>
     */
    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array;
}
