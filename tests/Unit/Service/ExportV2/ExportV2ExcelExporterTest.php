<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ExportV2;

use App\Entity\CampagneCollecte;
use App\Service\Export\ExportBranding;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Table;
use App\Service\ExportV2\ExportV2ExcelExporter;
use App\Service\ProjectDirProvider;
use Davidannebicque\HtmlToSpreadsheetBundle\Html\AttributeValidator;
use Davidannebicque\HtmlToSpreadsheetBundle\Html\HtmlTableInterpreter;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Response\ExcelResponseFactory;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\SpreadsheetRenderer;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Styler\SheetStyler;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Styler\StyleRegistry;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class ExportV2ExcelExporterTest extends TestCase
{
    public function testExportBuildsStyledSpreadsheetWithAboutSheetAndBanner(): void
    {
        $exporter = $this->createExporter();
        $campagne = (new CampagneCollecte())->setLibelle('2026-2027')->setAnnee(2027);

        $table = new ExportV2Table(
            title: 'Synthèse offre de formation',
            subtitle: 'Périmètre : Toutes les composantes',
            sheetTitle: 'Synthèse offre',
            filenamePrefix: 'export-v2-synthese',
            columns: [
                new ExportV2Column('base_composante', 'Composante'),
                new ExportV2Column('base_mention', 'Mention'),
                new ExportV2Column('dpe_remplissage', 'Remplissage (%)', align: 'right', type: 'number'),
            ],
            rows: [
                ['UFR Sciences', 'Master - Informatique', 87.5],
                ['IUT', 'BUT - MMI', ''],
            ],
            totalRows: 2,
        );

        $response = $exporter->export($table, $campagne);
        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );
        self::assertStringContainsString('export-v2-synthese', (string)$response->headers->get('Content-Disposition'));

        $spreadsheet = $this->loadSpreadsheet($response->getCallback());
        self::assertNotNull($spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE));
        self::assertCount(2, $spreadsheet->getSheet(0)->getDrawingCollection());

        $rows = $spreadsheet->getSheet(0)->toArray(null, true, false);
        self::assertSame('Synthèse offre de formation', $rows[0][2]);
        self::assertStringContainsString('Campagne 2026-2027', (string)$rows[1][0]);
        self::assertSame(['Composante', 'Mention', 'Remplissage (%)'], $rows[3]);
        self::assertSame(['UFR Sciences', 'Master - Informatique', 87.5], $rows[4]);
        self::assertSame(['IUT', 'BUT - MMI', null], $rows[5]);
    }

    private function createExporter(): ExportV2ExcelExporter
    {
        $projectDir = dirname(__DIR__, 4);
        $twig = new Environment(new FilesystemLoader($projectDir . '/templates'), [
            'strict_variables' => true,
        ]);
        $interpreter = new HtmlTableInterpreter(
            new SheetStyler(new StyleRegistry()),
            new AttributeValidator(true),
        );
        $responseFactory = new ExcelResponseFactory();
        $baseRenderer = new SpreadsheetRenderer($twig, $interpreter, $responseFactory);
        $renderer = new OreofSpreadsheetRenderer(
            $baseRenderer,
            $responseFactory,
            new ExportBranding(new ProjectDirProvider($projectDir)),
        );

        return new ExportV2ExcelExporter($renderer);
    }

    private function loadSpreadsheet(?callable $callback): Spreadsheet
    {
        self::assertNotNull($callback);

        ob_start();
        $callback();
        $content = (string)ob_get_clean();

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_v2_test_');
        self::assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $content);

        try {
            return IOFactory::load($tmpFile);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testExportHandlesEmptyRowsGracefully(): void
    {
        $exporter = $this->createExporter();
        $table = new ExportV2Table(
            title: 'Export vide',
            subtitle: 'Périmètre : Aucun résultat',
            sheetTitle: 'Export vide',
            filenamePrefix: 'export-v2-vide',
            columns: [
                new ExportV2Column('base_composante', 'Composante'),
                new ExportV2Column('base_parcours', 'Parcours'),
            ],
            rows: [],
            totalRows: 0,
        );

        $response = $exporter->export($table);
        self::assertInstanceOf(StreamedResponse::class, $response);

        $spreadsheet = $this->loadSpreadsheet($response->getCallback());
        $rows = $spreadsheet->getSheet(0)->toArray();
        self::assertSame('Aucune donnée disponible pour ces critères', $rows[4][0]);
    }
}
