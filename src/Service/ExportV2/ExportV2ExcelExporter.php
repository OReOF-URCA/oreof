<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\CampagneCollecte;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Service\ExportV2\Dto\ExportV2Table;
use App\Utils\Tools;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExportV2ExcelExporter
{
    private const TEMPLATE = 'export_v2/export_excel.html.twig';

    public function __construct(
        private OreofSpreadsheetRenderer $spreadsheetRenderer,
    )
    {
    }

    public function export(ExportV2Table $table, ?CampagneCollecte $campagne = null): Response
    {
        $nbCols = max(1, count($table->columns));
        $lastCol = Coordinate::stringFromColumnIndex($nbCols);
        $suffix = (new DateTimeImmutable())->format('Ymd-His');
        $filename = (string)Tools::FileName($table->filenamePrefix . '-' . $suffix, 60) . '.xlsx';

        return $this->spreadsheetRenderer->renderFromTemplate(
            self::TEMPLATE,
            [
                'sheet_title' => $table->sheetTitle,
                'last_col' => $lastCol,
                'columns' => $table->columns,
                'rows' => $table->rows,
            ],
            $filename,
            [
                'official' => false,
                'title' => $table->title,
                'subtitle' => $table->subtitle,
                'campagne' => $campagne,
                'bannerBottomRow' => 2,
            ],
        );
    }
}
