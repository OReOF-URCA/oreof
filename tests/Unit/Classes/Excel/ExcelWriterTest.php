<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classes\Excel;

use App\Classes\Excel\ExcelWriter;
use App\DTO\DiffObject;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class ExcelWriterTest extends TestCase
{
    public function testAdaptRowHeightToContentRespectsMinimumHeightOnEmptyOrShortContent(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('A', 40);
        $writer->writeCellXY('A', 2, 'Court', ['wrap' => true]);

        $height = $writer->adaptRowHeightToContent(2, 29.0);

        self::assertSame(29.0, $height);
        self::assertSame(29.0, $sheet->getRowDimension(2)->getRowHeight());

        // Fallback sur la hauteur existante lorsque minHeight vaut null
        $writer->getRowDimension(3, 33.5);
        $writer->writeCellXY('A', 3, 'Court', ['wrap' => true]);
        self::assertSame(33.5, $writer->adaptRowHeightToContent(3));

        // Fallback à 25.0 lorsque aucune hauteur n'est définie (-1) et minHeight est null
        $writer->writeCellXY('A', 4, 'Court', ['wrap' => true]);
        self::assertSame(25.0, $writer->adaptRowHeightToContent(4));
    }

    private function createWriter(): ExcelWriter
    {
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn(dirname(__DIR__, 4));

        $writer = new ExcelWriter($kernel);
        $writer->nouveauFichier('Test');

        return $writer;
    }

    public function testAdaptRowHeightToContentExpandsForLongWrappedText(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('B', 15);
        $longText = str_repeat('MotLongAvecContenu ', 15);
        $writer->writeCellXY('B', 5, $longText, ['wrap' => true]);

        $height = $writer->adaptRowHeightToContent(5, 25.0);

        self::assertGreaterThan(100.0, $height);
        self::assertSame($height, $sheet->getRowDimension(5)->getRowHeight());
    }

    public function testAdaptRowHeightToContentEnablesWrapAndExpandsOnExplicitNewlines(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('C', 50);
        $writer->writeCellXY('C', 6, "Ligne 1\nLigne 2\nLigne 3\nLigne 4");

        $height = $writer->adaptRowHeightToContent(6, 20.0);

        self::assertTrue($sheet->getCell('C6')->getStyle()->getAlignment()->getWrapText());
        self::assertGreaterThan(55.0, $height);
    }

    public function testAdaptRowHeightToContentUsesCombinedWidthForHorizontalMerges(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('A', 12);
        $writer->getColumnDimension('B', 12);
        $writer->getColumnDimension('C', 12);
        $writer->getColumnDimension('D', 12);
        $writer->getColumnDimension('E', 12);

        $text = str_repeat('Texte assez long pour tenir sur peu de lignes si fusionné ', 4);

        // Cellule non fusionnée (largeur 12)
        $writer->writeCellXY('A', 2, $text, ['wrap' => true]);
        $unmergedHeight = $writer->adaptRowHeightToContent(2, 20.0);

        // Cellule fusionnée horizontalement A3:E3 (largeur cumulée 60)
        $writer->mergeCells('A3:E3');
        $writer->writeCellXY('A', 3, $text, ['wrap' => true]);
        $mergedHeight = $writer->adaptRowHeightToContent(3, 20.0);

        self::assertLessThan($unmergedHeight, $mergedHeight);
        self::assertGreaterThan(20.0, $mergedHeight);
    }

    public function testAdaptRowHeightToContentSupportsRichTextIncludingBold(): void
    {
        $writer = $this->createWriter();
        $writer->getColumnDimension('A', 18);

        $richText = new RichText();
        $oldRun = $richText->createTextRun(str_repeat('Ancien texte barré ', 6));
        $oldRun->getFont()?->setStrikethrough(true);
        $richText->createTextRun("\n");
        $newRun = $richText->createTextRun(str_repeat('Nouveau texte en gras ', 6));
        $newRun->getFont()?->setBold(true);

        $writer->writeCellXY('A', 4, $richText, ['wrap' => true]);
        $height = $writer->adaptRowHeightToContent(4, 25.0);

        self::assertGreaterThan(100.0, $height);
    }

    public function testAdaptRowHeightToContentIgnoresFormulasRotatedAndUnwrappedSingleLine(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('A', 10);

        // Formule longue ignorée
        $writer->writeCellXY('A', 2, '=SUM(' . str_repeat('A1,', 20) . 'A2)', ['wrap' => true]);
        self::assertSame(20.0, $writer->adaptRowHeightToContent(2, 20.0));

        // Texte sans wrap et sans \n ignoré
        $writer->writeCellXY('A', 3, str_repeat('SansWrapLongTexte ', 10));
        self::assertSame(20.0, $writer->adaptRowHeightToContent(3, 20.0));

        // Texte vertical (rotation = 90) ignoré
        $writer->writeCellXY('A', 4, str_repeat('VerticalTexte ', 10), ['wrap' => true]);
        $writer->orientationCellXY(1, 4, 'vertical');
        self::assertSame(20.0, $writer->adaptRowHeightToContent(4, 20.0));
        self::assertSame(90, $sheet->getCell('A4')->getStyle()->getAlignment()->getTextRotation());
    }

    public function testAdaptRowsHeightRangeExpandsVerticallyMergedCellsProportionally(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('A', 15);
        $writer->mergeCells('A10:A12');
        $writer->writeCellXY('A', 10, str_repeat('Intitulé UE très long qui nécessite plusieurs lignes ', 5), ['wrap' => true]);

        $writer->adaptRowsHeightRange(10, 12, 20.0);

        $h10 = $sheet->getRowDimension(10)->getRowHeight();
        $h11 = $sheet->getRowDimension(11)->getRowHeight();
        $h12 = $sheet->getRowDimension(12)->getRowHeight();

        self::assertSame($h10, $h11);
        self::assertSame($h11, $h12);
        self::assertGreaterThan(60.0, $h10 + $h11 + $h12);
    }

    public function testWriteCellXYDiffAppliesWrapAndOptionsOnRichTextDiffs(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $diff = new DiffObject('Ancienne valeur longue', 'Nouvelle valeur longue');
        $writer->writeCellXYDiff('A', 5, $diff, [
            'withNewLine' => true,
            'wrap' => true,
            'style' => 'HORIZONTAL_CENTER',
            'valign' => 'VERTICAL_CENTER',
        ]);

        // Ne doit pas passer à -2 lorsque la hauteur initiale vaut -1
        self::assertSame(-1.0, (float)$sheet->getRowDimension(5)->getRowHeight());
        self::assertInstanceOf(RichText::class, $sheet->getCell('A5')->getValue());
        self::assertTrue($sheet->getCell('A5')->getStyle()->getAlignment()->getWrapText());
        self::assertSame('center', $sheet->getCell('A5')->getStyle()->getAlignment()->getHorizontal());
        self::assertSame('center', $sheet->getCell('A5')->getStyle()->getAlignment()->getVertical());
    }

    public function testWriteCellXYDiffWithoutWithNewLineStillAppliesWrapOption(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $diff = new DiffObject('10', '20');
        $writer->writeCellXYDiff('B', 6, $diff, ['wrap' => true]);

        self::assertInstanceOf(RichText::class, $sheet->getCell('B6')->getValue());
        self::assertTrue($sheet->getCell('B6')->getStyle()->getAlignment()->getWrapText());
    }

    public function testWriteCellXYDiffWithNewLineDoublesExistingPositiveRowHeight(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getRowDimension(7, 22.0);
        $diff = new DiffObject('Avant', 'Après');
        $writer->writeCellXYDiff('A', 7, $diff, ['withNewLine' => true]);

        self::assertSame(44.0, $sheet->getRowDimension(7)->getRowHeight());
    }

    public function testAdaptVerticallyMergedCellsHeightDoesNotShrinkWhenAlreadySufficient(): void
    {
        $writer = $this->createWriter();
        $sheet = $writer->getSheet();
        self::assertNotNull($sheet);

        $writer->getColumnDimension('A', 40);
        $writer->getRowDimension(2, 45.0);
        $writer->getRowDimension(3, 45.0);
        $writer->mergeCells('A2:A3');
        $writer->writeCellXY('A', 2, 'UE courte', ['wrap' => true]);

        $writer->adaptVerticallyMergedCellsHeight(2, 3, 25.0);

        self::assertSame(45.0, $sheet->getRowDimension(2)->getRowHeight());
        self::assertSame(45.0, $sheet->getRowDimension(3)->getRowHeight());
    }

    public function testSaveFichierAppendsAboutSheetForStandardExportAndPreservesActiveSheet(): void
    {
        $writer = $this->createWriter();
        $writer->writeCellXY('A', 1, 'Donnée');

        $tmpDir = sys_get_temp_dir() . '/oreof_excel_writer_test_' . uniqid('', true) . '/';
        mkdir($tmpDir, 0777, true);

        try {
            $path = $writer->saveFichier('export-standard', $tmpDir, official: false);
            self::assertFileExists($path);

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            self::assertSame(0, $spreadsheet->getActiveSheetIndex());
            $dataSheet = $spreadsheet->getSheet(0);
            self::assertSame('export-standard', $dataSheet->getCell('C1')->getValue());
            self::assertSame('Donnée', $dataSheet->getCell('A4')->getValue());
            self::assertCount(2, $dataSheet->getDrawingCollection());
            self::assertNotNull($spreadsheet->getSheetByName(\App\Service\Export\ExportBranding::ABOUT_SHEET_TITLE));
        } finally {
            array_map('unlink', glob($tmpDir . '*') ?: []);
            @rmdir($tmpDir);
        }
    }

    public function testSaveFichierDefaultsToOfficialAndOmitsAboutSheet(): void
    {
        $writer = $this->createWriter();
        $writer->writeCellXY('A', 1, 'Donnée officielle');

        $tmpDir = sys_get_temp_dir() . '/oreof_excel_writer_default_test_' . uniqid('', true) . '/';
        mkdir($tmpDir, 0777, true);

        try {
            $path = $writer->saveFichier('export-defaut', $tmpDir);
            self::assertFileExists($path);

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            self::assertSame(0, $spreadsheet->getActiveSheetIndex());
            $dataSheet = $spreadsheet->getSheet(0);
            self::assertSame('Donnée officielle', $dataSheet->getCell('A1')->getValue());
            self::assertCount(0, $dataSheet->getDrawingCollection());
            self::assertNull($spreadsheet->getSheetByName(\App\Service\Export\ExportBranding::ABOUT_SHEET_TITLE));
            self::assertStringStartsWith(
                \App\Service\Export\ExportBranding::INSTITUTION_NAME,
                $spreadsheet->getProperties()->getCreator()
            );
        } finally {
            array_map('unlink', glob($tmpDir . '*') ?: []);
            @rmdir($tmpDir);
        }
    }

    public function testCreateFromOfficialMcccTemplateOmitsAboutSheetAndPreservesCustomFooter(): void
    {
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn(dirname(__DIR__, 4));

        $writer = new ExcelWriter($kernel);
        $writer->createFromTemplate('Annexe_MCCC.xlsx');

        $sheet = $writer->getSpreadsheet()?->getSheet(0);
        self::assertNotNull($sheet);
        $sheet->getHeaderFooter()->setOddFooter('&L&BCFVU URCA&RPage &P');

        $tmpDir = sys_get_temp_dir() . '/oreof_mccc_test_' . uniqid('', true) . '/';
        mkdir($tmpDir, 0777, true);

        try {
            $path = $writer->saveFichier('annexe-mccc-test', $tmpDir);
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);

            self::assertNull($spreadsheet->getSheetByName(\App\Service\Export\ExportBranding::ABOUT_SHEET_TITLE));
            self::assertSame('&L&BCFVU URCA&RPage &P', $spreadsheet->getSheet(0)->getHeaderFooter()->getOddFooter());
        } finally {
            array_map('unlink', glob($tmpDir . '*') ?: []);
            @rmdir($tmpDir);
        }
    }
}
