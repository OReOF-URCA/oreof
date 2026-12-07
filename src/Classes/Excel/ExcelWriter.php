<?php

namespace App\Classes\Excel;

use App\DTO\DiffObject;
use App\Service\Export\ExportBranding;
use App\Service\ProjectDirProvider;
use App\Utils\Tools;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\SheetView;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;

class ExcelWriter
{
    protected ?Spreadsheet $spreadsheet;
    protected ?Worksheet $sheet;
    protected string $dir;
    protected bool $officialTemplate = false;
    private readonly ExportBranding $branding;

    public function __construct(KernelInterface $kernel, ?ExportBranding $branding = null)
    {
        $projectDir = $kernel->getProjectDir();
        $this->dir = $projectDir . '/public/modeles/';
        $this->branding = $branding ?? new ExportBranding(new ProjectDirProvider($projectDir));
    }

    public function nouveauFichier(string $libelle = ''): void
    {
        $this->officialTemplate = false;
        $this->spreadsheet = new Spreadsheet();
        $this->spreadsheet->removeSheetByIndex(0);
        if ($libelle !== '') {
            $this->createSheet($libelle);
        }
    }

    public function createSheet(string $libelle): void
    {
        $this->spreadsheet->createSheet()->setTitle($libelle);
        $this->sheet = $this->spreadsheet->getSheetByName($libelle);
        $this->sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    }

    public function setSheet(?Worksheet $sheet): void
    {
        $this->sheet = $sheet;
    }


    public function writeCellXY(int|string $col, int $row, mixed $value = '', array $options = []): void
    {
        if (is_string($col)) {
            $col = Coordinate::columnIndexFromString($col);
        }

        $this->sheet->setCellValue([$col, $row], $value);
        $this->applyCellOptions($col, $row, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function applyCellOptions(int $col, int $row, array $options, bool $skipFontStyle = false): void
    {
        foreach ($options as $key => $valeur) {
            switch ($key) {
                case 'style':
                    switch ($valeur) {
                        case 'HORIZONTAL_RIGHT':
                            $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            break;
                        case 'HORIZONTAL_CENTER':
                            $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                            break;
                        case 'numerique':
                            $this->sheet->getCell([$col, $row])->getStyle()->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                            break;
                    }
                    break;
                case 'valign':
                    switch ($valeur) {
                        case 'VERTICAL_TOP':
                            $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
                            break;
                        case 'VERTICAL_CENTER':
                            $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                            break;
                        case 'VERTICAL_BOTTOM':
                            $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setVertical(Alignment::VERTICAL_BOTTOM);
                            break;
                    }
                    break;
                case 'number_format':
                    $this->sheet->getCell([$col, $row])->getStyle()->getNumberFormat()->setFormatCode($valeur);
                    break;
                case 'color':
                    if ($skipFontStyle) {
                        break;
                    }
                    if (str_starts_with($valeur, '#')) {
                        $valeur = mb_substr($valeur, 1, mb_strlen($valeur));
                    }

                    $this->sheet->getCell([$col, $row])->getStyle()->getFont()->getColor()->setARGB('FF' . $valeur);
                    break;
                case 'bgcolor':
                    if ($valeur === 'none') {
                        $this->sheet->getCell([$col, $row])->getStyle()->getFill()->setFillType(Fill::FILL_NONE);
                    } else {
                        if (str_starts_with($valeur, '#')) {
                            $valeur = mb_substr($valeur, 1, mb_strlen($valeur));
                        }
                        $this->sheet->getCell([$col, $row])->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($valeur);
                    }
                    break;
                case 'font-size':
                    $this->sheet->getCell([$col, $row])->getStyle()->getFont()->setSize($valeur);
                    break;
                case 'font-weight':
                    if (!$skipFontStyle) {
                        $this->sheet->getCell([$col, $row])->getStyle()->getFont()->setBold($valeur);
                    }
                    break;
                case 'font-italic':
                    if (!$skipFontStyle) {
                        $this->sheet->getCell([$col, $row])->getStyle()->getFont()->setItalic(true);
                    }
                    break;
                case 'wrap':
                    if ($valeur === true) {
                        $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setWrapText(true);
                    }
                    break;
                case 'pourcentage':
                    $this->sheet->getCell([$col, $row])->getStyle()->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);
                    break;
                case 'bold':
                    if (!$skipFontStyle && $valeur === true) {
                        $this->sheet->getCell([$col, $row])->getStyle()->getFont()->setBold(true);
                    }
                    break;
            }
        }
    }

    /**
     * Ecriture d'une cellule d'en-tete avec un style par defaut.
     * Les options passees en argument surchargent les valeurs par defaut.
     */
    public function writeCellXYHeader(int|string $col, int $row, mixed $value = '', array $options = []): void
    {
        $headerOptions = array_merge([
            'bgcolor' => '#D9E1F2',
            'bold' => true,
            'style' => 'HORIZONTAL_CENTER',
            'valign' => 'VERTICAL_CENTER',
            'wrap' => true,
        ], $options);

        $this->writeCellXY($col, $row, $value, $headerOptions);

        if (($options['border'] ?? true) === true) {
            $cell = (is_int($col) ? Coordinate::stringFromColumnIndex($col) : $col) . $row;
            $this->borderCells($cell);
        }
    }

    public function writeCellName(string $adresse, mixed $value, array $options = []): void
    {
        $this->sheet->setCellValue($adresse, $value);

        if (array_key_exists('style', $options)) {
            //style n'est pas un tableau
            switch ($options['style']) {
                case 'HORIZONTAL_RIGHT':
                    $this->sheet->getStyle($adresse)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    break;
                case 'HORIZONTAL_CENTER':
                    $this->sheet->getStyle($adresse)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    break;
                case 'numerique':
                    $this->sheet->getStyle($adresse)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                    break;
                case 'numerique3':
                    $this->sheet->getStyle($adresse)->getNumberFormat()->setFormatCode('#,##0.000');
                    break;
            }
        }
    }

    public function colorCellXY(int $col, int $lig, string $couleur): void
    {
        $cell = Coordinate::stringFromColumnIndex($col) . $lig;
        $this->colorCells($cell, $couleur);
    }

    public function colorCells(string $cells, string $couleur): void
    {
        $this->sheet->getStyle($cells)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB($couleur);
    }

    public function borderCellsRange(int $col1, int $lig1, int $col2, int $lig2): void
    {
        if ($col1 < $col2) {
            $cell1 = Coordinate::stringFromColumnIndex($col1) . $lig1;
            $cell2 = Coordinate::stringFromColumnIndex($col2) . $lig2;
            $this->borderCells($cell1 . ':' . $cell2);
        }
    }

    public function borderCells(string $cells): void
    {
        $this->sheet->getStyle($cells)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    public function borderOutsiteInside(int $col1, int $lig1, int $col2, int $lig2): void
    {
        if ($col1 <= $col2) {
            $cell1 = Coordinate::stringFromColumnIndex($col1) . $lig1;
            $cell2 = Coordinate::stringFromColumnIndex($col2) . $lig2;


            $this->sheet->getStyle($cell1 . ':' . $cell2)->getBorders()->getInside()->setBorderStyle(Border::BORDER_THIN);
            $this->sheet->getStyle($cell1 . ':' . $cell2)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM);
        }
    }

    public function getRowDimension(int $ligne, float|int $taille): void
    {
        $this->sheet->getRowDimension($ligne)->setRowHeight($taille);
    }

    public function getColumnDimension(string $col, int $taille): void
    {
        $this->sheet->getColumnDimension($col)->setWidth($taille);
    }

    public function mergeCellsCaR(int $col1, int $lig1, int $col2, int $lig2): void
    {
        if ($col1 <= $col2) {
            $cell1 = Coordinate::stringFromColumnIndex($col1) . $lig1;
            $cell2 = Coordinate::stringFromColumnIndex($col2) . $lig2;
            $this->mergeCells($cell1 . ':' . $cell2);
        }
    }

    public function mergeCells(string $cells, string $behaviour = Worksheet::MERGE_CELL_CONTENT_EMPTY): void
    {
        $this->sheet->mergeCells($cells, $behaviour);
    }

    public function borderBottomCellsRange(int $col1, int $lig1, int $col2, int $lig2, array $array): void
    {
        $color = $array['color'];
        if (str_starts_with($color, '#')) {
            $color = mb_substr($color, 1, mb_strlen($color));
        }

        $cell1 = Coordinate::stringFromColumnIndex($col1) . $lig1;
        $cell2 = Coordinate::stringFromColumnIndex($col2) . $lig2;
        $this->sheet->getStyle($cell1 . ':' . $cell2)->getBorders()->getBottom()->setBorderStyle($array['size'])->getColor()->setARGB('FF' . $color);
    }

    public function getColumnsAutoSize(string $depart, string $fin): void
    {
        foreach (range($depart, $fin) as $columnID) {
            $this->sheet->getColumnDimension($columnID)->setAutoSize(true);
        }
    }

    public function getColumnsAutoSizeInt(int $depart, int $fin): void
    {
        for ($columnID = $depart; $columnID <= $fin; $columnID++) {
            $this->sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnID))->setAutoSize(true);
        }
    }

    public function setSpreadsheet(Spreadsheet $sheet): void
    {
        $this->spreadsheet = $sheet;
        //       if ($mcc === true) {
        //           foreach ($this->spreadsheet->getAllSheets() as $sh) {
        //               $sh->setShowGridlines(false);
        //               //$sh->getProtection()->setSheet(true);
        //           }
        //       }
    }

    public function genereFichier(string $name, bool $grid = false, bool $official = true, bool $withAboutSheet = true, bool $withBanner = true): StreamedResponse
    {
        $isOfficial = $official || $this->officialTemplate;
        if (!$isOfficial && $withBanner) {
            foreach ($this->spreadsheet->getAllSheets() as $sh) {
                $this->branding->prependSheetBanner($sh, $name, false);
            }
        }
        $this->pageSetup($name, $isOfficial);
        foreach ($this->spreadsheet->getAllSheets() as $shh) {
            $sh = $this->spreadsheet->setActiveSheetIndex($this->spreadsheet->getIndex($shh));
            $sh->setShowGridlines($grid);
            $sh->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A3);
            $sh->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
            $sh->getPageSetup()->setFitToPage(true);
            $sh->getPageSetup()->setFitToWidth(1);
            $sh->getPageSetup()->setFitToHeight(1);
            $sh->getPageMargins()->setTop(1);
            $sh->getPageMargins()->setRight(0.75);
            $sh->getPageMargins()->setLeft(0.75);
            $sh->getPageMargins()->setBottom(1);
        }

        if (!$isOfficial && $withAboutSheet) {
            $this->branding->appendAboutSheet($this->spreadsheet, $name);
        }

        if ($this->spreadsheet->getSheetCount() > 0) {
            $this->setActiveSheetIndex(0);
            $this->setSelectedCells('A1');
        }
        $writer = new Xlsx($this->spreadsheet);

        return new StreamedResponse(
            static function () use ($writer) {
                $writer->save('php://output');
            },
            200,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment;filename="' . $name . '.xlsx"',
            ]
        );
    }

    public function saveFichier(string $name, string $dir, bool $official = true, bool $withAboutSheet = true, bool $withBanner = true): string
    {
        $dir = Tools::formatDir($dir);
        $isOfficial = $official || $this->officialTemplate;
        if (!$isOfficial && $withBanner) {
            foreach ($this->spreadsheet->getAllSheets() as $sh) {
                $this->branding->prependSheetBanner($sh, $name, false);
            }
        }
        $this->pageSetup($name, $isOfficial);
        if (!$isOfficial && $withAboutSheet) {
            $this->branding->appendAboutSheet($this->spreadsheet, $name);
        }
        if ($this->spreadsheet->getSheetCount() > 0) {
            $this->setActiveSheetIndex(0);
            $this->setSelectedCells('A1');
        }
        $writer = new Xlsx($this->spreadsheet);
        $writer->save($dir . $name . '.xlsx');

        return $dir . $name . '.xlsx';
    }

    public function pageSetup(string $name, bool $official = true): void
    {
        $isOfficial = $official || $this->officialTemplate;
        $this->branding->applyWorkbookMetadata($this->spreadsheet, $name, null, $isOfficial);

        foreach ($this->spreadsheet->getAllSheets() as $sheet) {
            $this->branding->applyPrintHeaderFooter($sheet, $name, $isOfficial, true);
        }

        $activeSheet = $this->spreadsheet->getActiveSheet();
        $activeSheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $activeSheet->setShowGridlines(true); //affichage de la grille
        $activeSheet->setPrintGridlines(false); //affichage de la grille
    }

    public function setPaperSize(int $size): void
    {
        $this->spreadsheet->getActiveSheet()->getPageSetup()->setPaperSize($size);
    }

    public function createFromTemplate(string $fichier): void
    {
        $this->officialTemplate = str_contains($fichier, 'Annexe_MCCC');
        $inputFileType = 'Xlsx'; // Xlsx - Xml - Ods - Slk - Gnumeric - Csv
        $inputFileName = $this->dir . $fichier;

        /**  Create a new Reader of the type defined in $inputFileType  **/
        try {
            $reader = IOFactory::createReader($inputFileType);
            /**  Load $inputFileName to a Spreadsheet Object  **/
            $this->spreadsheet = $reader->load($inputFileName);
        } catch (Exception $e) {
            throw new \RuntimeException('Le modèle n\'existe pas');
        }
    }

    public function orientationCellXY(int $col, int $ligne, string $orientation): void
    {
        $cell1 = Coordinate::stringFromColumnIndex($col) . $ligne;
        switch ($orientation) {
            case 'vertical':
                $this->sheet->getStyle($cell1)->getAlignment()->setTextRotation(90);
                $this->sheet->getStyle($cell1)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                break;
        }
    }

    public function insertNewRowBefore(int $ligne): void
    {
        $this->sheet->insertNewRowBefore($ligne);
    }

    public function removeRow(int $ligne): void
    {
        $this->sheet->removeRow($ligne);
    }

    public function copyFromCellToCell(string $source, string $dest): void
    {
        $this->sheet->setCellValue($dest, $this->sheet->getCell($source)->getValue());
    }

    public function removeColumn(string|int $column, int $nbCol): void
    {
        if (is_int($column)) {
            $column = Coordinate::stringFromColumnIndex($column);
        }
        $this->sheet->removeColumn($column, $nbCol);
    }

    public function getRowAutosize(int $ligne): void
    {
        $this->sheet->getRowDimension($ligne)->setRowHeight(-1);
    }

    public function setOrientationPage(string $orientation = PageSetup::ORIENTATION_LANDSCAPE): void
    {
        $this->sheet->getPageSetup()->setOrientation($orientation);
    }

    public function setPrintArea(string $string): void
    {
        $this->sheet->getPageSetup()->setPrintArea($string);
    }

    public function unMergeCells(string $string): void
    {
        $this->sheet->unmergeCells($string);
    }

    public function setActiveSheetIndex(int $int): void
    {
        $this->spreadsheet->setActiveSheetIndex($int);
        $this->sheet = $this->spreadsheet->getActiveSheet();
    }

    public function setSelectedCells(string $string): void
    {
        $this->sheet->setSelectedCells($string);
    }

    public function getSheetByName(string $page_modele): Worksheet
    {
        return $this->spreadsheet->getSheetByName($page_modele);
    }

    public function addSheet(Worksheet $clonedWorksheet, int $index): void
    {
        $this->spreadsheet->addSheet($clonedWorksheet, $index);
    }

    public function removeSheetByIndex(int $int): void
    {
        $this->spreadsheet->removeSheetByIndex($int);
    }

    public function getSpreadsheet(): ?Spreadsheet
    {
        return $this->spreadsheet;
    }

    public function getSheet(): ?Worksheet
    {
        return $this->sheet;
    }

    public function configSheet(array $array): void
    {
        $sv = new SheetView();
        if (array_key_exists('zoom', $array)) {
            $sv->setZoomScale($array['zoom']);
            $sv->setZoomScaleNormal($array['zoom']);
        }

        $this->sheet->setSheetView(
            $sv
        );

        if (array_key_exists('topLeftCell', $array)) {
            $this->sheet->setTopLeftCell($array['topLeftCell']);
        }
    }

    public function setRangeStyle(string $string, array $array): void
    {
        $this->sheet->getStyle($string)->applyFromArray($array);
    }

    public function cellStyle(string $string, array $array): void
    {
        $this->sheet->getStyle($string)->applyFromArray($array);
    }

    public function insertNewColumnBefore(int|string $colUe): void
    {
        if (is_int($colUe)) {
            $colUe = Coordinate::stringFromColumnIndex($colUe);
        }

        $this->sheet->insertNewColumnBefore($colUe);
    }

    public function setRepeatRows(int $debut, int $fin): void
    {
        $this->sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($debut, $fin);
    }

    /**
     * Mise en forme d'une cellule avec une différence entre deux valeurs
     */
    public function writeCellXYDiff(
        int|string $col,
        int $row,
        ?DiffObject $diffObject,
        array $options = []
    ): void {
        if ($diffObject !== null) {
            if (is_string($col)) {
                $col = (int)Coordinate::columnIndexFromString($col);
            }

            if ($diffObject->isDifferent()) {
                $richText = new RichText();
                if ($diffObject->original !== null && $diffObject->original !== '') {
                    $ancienneValeur = $richText->createTextRun((string)$diffObject->original);
                    $ancienneValeur->getFont()?->setStrikethrough(true);
                    $ancienneValeur->getFont()?->setColor(new Color(Color::COLOR_RED));
                }

                if (($options['withNewLine'] ?? false) === true) {
                    $richText->createTextRun("\n");
                    $this->sheet->getCell([$col, $row])->getStyle()->getAlignment()->setWrapText(true);
                    $currentSize = $this->sheet->getRowDimension($row)->getRowHeight();
                    if ($currentSize > 0) {
                        $this->getRowDimension($row, $currentSize * 2);
                    }
                }

                if ($diffObject->new !== null && $diffObject->new !== '') {
                    $colorNew = new Color(Color::COLOR_DARKGREEN);
                    if (($options['withLighterGreen'] ?? false) === true) {
                        // vert clair
                        $colorNew = new Color('34EB67');
                    }

                    $nouvelleValeur = $richText->createTextRun((string)$diffObject->new);
                    $nouvelleValeur->getFont()?->setStrikethrough(false);
                    $nouvelleValeur->getFont()?->setBold(true);
                    $nouvelleValeur->getFont()?->setColor($colorNew);
                }

                $this->sheet->setCellValue([$col, $row], $richText);
                $this->applyCellOptions($col, $row, $options, true);
            } else {
                $this->writeCellXY($col, $row, $diffObject->original, $options);
            }
        }
    }

    /**
     * Active ou désactive le retour à la ligne automatique sur une cellule.
     *
     * @param string|array{0:int,1:int} $cell
     */
    public function setCellWrap(string|array $cell, bool $wrap = true): void
    {
        $this->sheet->getCell($cell)->getStyle()->getAlignment()->setWrapText($wrap);
    }

    /**
     * Adapte la hauteur d'une ligne au contenu de ses cellules (en tenant compte
     * des retours à la ligne et des fusions horizontales), avec une hauteur minimale.
     */
    public function adaptRowHeightToContent(int $row, ?float $minHeight = null, ?int $maxCol = null): float
    {
        $currentHeight = $this->sheet->getRowDimension($row)->getRowHeight();
        $effectiveMin = $minHeight ?? ($currentHeight > 0 ? $currentHeight : 25.0);

        $horizontalMerges = [];
        $skippedCols = [];
        foreach ($this->sheet->getMergeCells() as $mergeRange) {
            [[$startCol, $startRow], [$endCol, $endRow]] = Coordinate::rangeBoundaries($mergeRange);

            if ($startRow === $row && $endRow === $row) {
                $horizontalMerges[$startCol] = $endCol;
                for ($c = $startCol + 1; $c <= $endCol; $c++) {
                    $skippedCols[$c] = true;
                }
            } elseif ($startRow <= $row && $endRow >= $row && $endRow > $startRow) {
                for ($c = $startCol; $c <= $endCol; $c++) {
                    $skippedCols[$c] = true;
                }
            }
        }

        $lastCol = $maxCol ?? Coordinate::columnIndexFromString($this->sheet->getHighestDataColumn($row));
        $maxHeight = $effectiveMin;

        for ($col = 1; $col <= $lastCol; $col++) {
            if (isset($skippedCols[$col])) {
                continue;
            }

            $cell = $this->sheet->getCell([$col, $row]);
            $value = $cell->getValue();
            $text = $this->extractCellPlainText($value);
            if ($text === '') {
                continue;
            }

            $style = $cell->getStyle();
            $alignment = $style->getAlignment();
            if ($alignment->getTextRotation() !== 0) {
                continue;
            }

            $hasNewline = str_contains($text, "\n");
            if (!$alignment->getWrapText() && !$hasNewline) {
                continue;
            }

            if ($hasNewline && !$alignment->getWrapText()) {
                $alignment->setWrapText(true);
            }

            $colEnd = $horizontalMerges[$col] ?? $col;
            $totalWidth = $this->getColumnsRangeWidth($col, $colEnd);
            $fontSize = (float)($style->getFont()->getSize() ?: 10.0);
            $isBold = $this->isCellOrRichTextBold($value, $style);
            $lines = $this->estimateWrappedLines($text, $totalWidth, $fontSize, $isBold);
            $neededHeight = $lines * ($fontSize * 1.4) + 6.0;

            if ($neededHeight > $maxHeight) {
                $maxHeight = $neededHeight;
            }
        }

        $finalHeight = max($effectiveMin, round($maxHeight, 2));
        $this->sheet->getRowDimension($row)->setRowHeight($finalHeight);

        return $finalHeight;
    }

    /**
     * Adapte les hauteurs d'une plage de lignes puis ajuste les cellules fusionnées verticalement.
     */
    public function adaptRowsHeightRange(int $startRow, int $endRow, ?float $minHeight = null): void
    {
        if ($endRow < $startRow) {
            return;
        }

        for ($row = $startRow; $row <= $endRow; $row++) {
            $this->adaptRowHeightToContent($row, $minHeight);
        }

        $this->adaptVerticallyMergedCellsHeight($startRow, $endRow, $minHeight ?? 25.0);
    }

    /**
     * Vérifie que les cellules fusionnées verticalement disposent d'une hauteur cumulée suffisante.
     */
    public function adaptVerticallyMergedCellsHeight(int $minRow = 1, ?int $maxRow = null, float $fallbackRowHeight = 25.0): void
    {
        foreach ($this->sheet->getMergeCells() as $mergeRange) {
            [[$startCol, $startRow], [$endCol, $endRow]] = Coordinate::rangeBoundaries($mergeRange);

            if ($endRow <= $startRow) {
                continue;
            }
            if ($endRow < $minRow || ($maxRow !== null && $startRow > $maxRow)) {
                continue;
            }

            $cell = $this->sheet->getCell([$startCol, $startRow]);
            $value = $cell->getValue();
            $text = $this->extractCellPlainText($value);
            if ($text === '') {
                continue;
            }

            $style = $cell->getStyle();
            $alignment = $style->getAlignment();
            if ($alignment->getTextRotation() !== 0) {
                continue;
            }

            $hasNewline = str_contains($text, "\n");
            if (!$alignment->getWrapText() && !$hasNewline) {
                continue;
            }

            if ($hasNewline && !$alignment->getWrapText()) {
                $alignment->setWrapText(true);
            }

            $totalWidth = $this->getColumnsRangeWidth($startCol, $endCol);
            $fontSize = (float)($style->getFont()->getSize() ?: 10.0);
            $isBold = $this->isCellOrRichTextBold($value, $style);
            $lines = $this->estimateWrappedLines($text, $totalWidth, $fontSize, $isBold);
            $neededHeight = $lines * ($fontSize * 1.4) + 6.0;

            $rowHeights = [];
            for ($r = $startRow; $r <= $endRow; $r++) {
                $h = $this->sheet->getRowDimension($r)->getRowHeight();
                $rowHeights[$r] = $h > 0 ? $h : $fallbackRowHeight;
            }

            $currentSum = array_sum($rowHeights);
            if ($neededHeight > $currentSum) {
                $extraPerRow = ($neededHeight - $currentSum) / ($endRow - $startRow + 1);
                for ($r = $startRow; $r <= $endRow; $r++) {
                    $this->sheet->getRowDimension($r)->setRowHeight(round($rowHeights[$r] + $extraPerRow, 2));
                }
            }
        }
    }

    private function extractCellPlainText(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($value instanceof RichText) {
            $text = $value->getPlainText();
        } elseif (is_string($value) && str_starts_with($value, '=')) {
            return '';
        } else {
            $text = (string)$value;
        }

        return trim($text) === '' ? '' : $text;
    }

    private function isCellOrRichTextBold(mixed $value, Style $style): bool
    {
        if ((bool)$style->getFont()->getBold()) {
            return true;
        }

        if ($value instanceof RichText) {
            foreach ($value->getRichTextElements() as $element) {
                if ($element->getFont()?->getBold() === true) {
                    return true;
                }
            }
        }

        return false;
    }

    private function getColumnsRangeWidth(int $startCol, int $endCol): float
    {
        $defaultWidth = $this->sheet->getDefaultColumnDimension()->getWidth();
        $fallback = $defaultWidth > 0 ? $defaultWidth : 8.43;
        $total = 0.0;

        for ($c = $startCol; $c <= $endCol; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $w = $this->sheet->getColumnDimension($colLetter)->getWidth();
            $total += $w > 0 ? $w : $fallback;
        }

        return $total;
    }

    private function estimateWrappedLines(string $text, float $colWidth, float $fontSize, bool $isBold): int
    {
        if ($text === '') {
            return 1;
        }

        $scale = 10.0 / max(6.0, $fontSize);
        $factor = $isBold ? 0.88 : 0.98;
        $charsPerLine = max(1, (int)floor(max(1.0, $colWidth - 0.8) * $scale * $factor));

        $lines = 0;
        $paragraphs = preg_split('/\r\n|\r|\n/', $text);
        if ($paragraphs === false) {
            return 1;
        }

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                $lines++;
                continue;
            }

            $words = preg_split('/\s+/u', $paragraph);
            if ($words === false) {
                $lines++;
                continue;
            }

            $currentLen = 0;
            $pLines = 1;
            foreach ($words as $word) {
                $wLen = mb_strlen($word);
                if ($currentLen === 0) {
                    if ($wLen > $charsPerLine) {
                        $pLines += (int)ceil($wLen / $charsPerLine) - 1;
                        $currentLen = $wLen % $charsPerLine;
                        if ($currentLen === 0) {
                            $currentLen = $charsPerLine;
                        }
                    } else {
                        $currentLen = $wLen;
                    }
                } elseif ($currentLen + 1 + $wLen <= $charsPerLine) {
                    $currentLen += 1 + $wLen;
                } else {
                    $pLines++;
                    if ($wLen > $charsPerLine) {
                        $pLines += (int)ceil($wLen / $charsPerLine) - 1;
                        $currentLen = $wLen % $charsPerLine;
                        if ($currentLen === 0) {
                            $currentLen = $charsPerLine;
                        }
                    } else {
                        $currentLen = $wLen;
                    }
                }
            }
            $lines += $pLines;
        }

        return max(1, $lines);
    }
}
