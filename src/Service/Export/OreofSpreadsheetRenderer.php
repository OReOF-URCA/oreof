<?php

declare(strict_types=1);

namespace App\Service\Export;

use DateTimeImmutable;
use DateTimeInterface;
use Davidannebicque\HtmlToSpreadsheetBundle\Html\HtmlToXlsxOptions;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Response\ExcelResponseFactory;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\SpreadsheetRenderer;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class OreofSpreadsheetRenderer
{
    public const string ABOUT_SHEET_TITLE = ExportBranding::ABOUT_SHEET_TITLE;

    public function __construct(
        private readonly SpreadsheetRenderer  $spreadsheetRenderer,
        private readonly ExcelResponseFactory $excelResponseFactory,
        private readonly ExportBranding       $branding,
    )
    {
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $options
     */
    public function renderFromTemplate(
        string             $template,
        array              $context = [],
        string             $filename = 'export.xlsx',
        array              $options = [],
        ?HtmlToXlsxOptions $xlsxOptions = null,
    ): Response
    {
        $spreadsheet = $this->createFromTemplate($template, $context, $options, $xlsxOptions);

        return $this->excelResponseFactory->streamWorkbook($spreadsheet, $filename);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $options
     */
    public function createFromTemplate(
        string             $template,
        array              $context = [],
        array              $options = [],
        ?HtmlToXlsxOptions $xlsxOptions = null,
    ): Spreadsheet
    {
        $resolved = $this->resolveOptions($options);

        $official = (bool)$resolved['official'];
        // Les documents officiels (MCCC, annexes de l'offre) ne reçoivent jamais d'onglet « À propos ».
        $withAboutSheet = $official ? false : (bool)($resolved['withAboutSheet'] ?? true);

        $title = $this->resolveTitle($resolved['title'], $context);
        $subtitle = $this->resolveNullableString($resolved['subtitle'] ?? ($context['subtitle'] ?? null));
        $campagne = $this->resolveCampagneLabel($resolved['campagne'] ?? ($context['campagne'] ?? null));
        $dateGeneration = $this->resolveDateGeneration($context['date_generation'] ?? null);

        $mergedContext = array_merge($context, [
            'xls_branding' => array_merge(
                $this->branding->getTwigContext($official),
                [
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'campagne' => $campagne,
                    'date_generation' => $dateGeneration,
                ],
            ),
        ]);

        $spreadsheet = $this->spreadsheetRenderer->createFromTemplate($template, $mergedContext, $xlsxOptions);

        $dataSheetsSummary = [];
        foreach ($spreadsheet->getAllSheets() as $index => $sheet) {
            $dataSheetsSummary[] = [
                'title' => $sheet->getTitle(),
                'rows' => $sheet->getHighestDataRow(),
            ];

            if ($index === 0 && $resolved['bannerBottomRow'] !== null) {
                $bannerRow = max(1, (int)$resolved['bannerBottomRow']);
                $highestCol = $sheet->getHighestColumn();
                $palette = $this->branding->getPalette();
                $sheet->getStyle(sprintf('A1:%s%d', $highestCol, $bannerRow))
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB(ltrim($palette['slateBg'], '#'));
                $this->branding->applyBottomAccentBorder(
                    $sheet,
                    sprintf('A%d:%s%d', $bannerRow, $highestCol, $bannerRow),
                    $official ? $palette['primary'] : $palette['accent'],
                );
            }

            $this->postProcessDrawings($sheet);
            $this->branding->applyPrintHeaderFooter(
                $sheet,
                $title,
                $official,
                (bool)$resolved['preserveFooter'],
            );
        }

        $subject = $this->resolveNullableString($resolved['subject']) ?? $subtitle;
        $this->branding->applyWorkbookMetadata($spreadsheet, $title, $subject, $official);

        if ($withAboutSheet && $spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE) === null) {
            $this->branding->appendAboutSheet(
                spreadsheet: $spreadsheet,
                title: $title,
                subtitle: $subtitle,
                campagne: $campagne,
                dateGeneration: $dateGeneration,
                aboutNotes: $this->resolveNullableString($resolved['aboutNotes']),
                dataSheetsSummary: $dataSheetsSummary,
            );
        }

        if ($spreadsheet->getSheetCount() > 0) {
            $spreadsheet->setActiveSheetIndex(0);
            $spreadsheet->getActiveSheet()->setSelectedCells('A1');
        }

        return $spreadsheet;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function resolveOptions(array $options): array
    {
        $resolver = new OptionsResolver();
        $resolver->setDefaults([
            'official' => true,
            'title' => null,
            'subtitle' => null,
            'campagne' => null,
            'subject' => null,
            'aboutNotes' => null,
            'withAboutSheet' => null,
            'bannerBottomRow' => null,
            'preserveFooter' => false,
        ]);

        $resolver->setAllowedTypes('official', 'bool');
        $resolver->setAllowedTypes('title', ['null', 'string']);
        $resolver->setAllowedTypes('subtitle', ['null', 'string']);
        $resolver->setAllowedTypes('campagne', ['null', 'string', 'object']);
        $resolver->setAllowedTypes('subject', ['null', 'string']);
        $resolver->setAllowedTypes('aboutNotes', ['null', 'string']);
        $resolver->setAllowedTypes('withAboutSheet', ['null', 'bool']);
        $resolver->setAllowedTypes('bannerBottomRow', ['null', 'int']);
        $resolver->setAllowedTypes('preserveFooter', 'bool');

        return $resolver->resolve($options);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveTitle(mixed $explicitTitle, array $context): string
    {
        if (is_string($explicitTitle) && trim($explicitTitle) !== '') {
            return trim($explicitTitle);
        }

        foreach (['titre_annexe', 'sheet_title', 'titre'] as $key) {
            if (isset($context[$key]) && is_string($context[$key]) && trim($context[$key]) !== '') {
                return trim($context[$key]);
            }
        }

        return 'Export ' . ExportBranding::APP_NAME;
    }

    private function resolveNullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function resolveCampagneLabel(mixed $campagne): ?string
    {
        if (is_string($campagne)) {
            $trimmed = trim($campagne);

            return $trimmed === '' ? null : $trimmed;
        }

        if (is_object($campagne) && method_exists($campagne, 'getLibelle')) {
            $libelle = $campagne->getLibelle();

            return is_string($libelle) && trim($libelle) !== '' ? trim($libelle) : null;
        }

        return null;
    }

    private function resolveDateGeneration(mixed $date): DateTimeInterface
    {
        if ($date instanceof DateTimeInterface) {
            return $date;
        }

        return new DateTimeImmutable();
    }

    private function postProcessDrawings(Worksheet $sheet): void
    {
        $drawings = $sheet->getDrawingCollection();
        if ($drawings->count() === 0) {
            return;
        }

        $sheet->calculateColumnWidths();

        foreach ($drawings as $drawing) {
            if (!$drawing instanceof BaseDrawing) {
                continue;
            }

            if ($drawing->getOffsetX() === 0) {
                $drawing->setOffsetX(6);
            }
            if ($drawing->getOffsetY() === 0) {
                $drawing->setOffsetY(4);
            }

            $coordinates = $drawing->getCoordinates();
            if ($coordinates === '') {
                continue;
            }

            [$colLetter] = Coordinate::coordinateFromString($coordinates);
            $pixelWidth = max(60, (int)$drawing->getWidth()) + $drawing->getOffsetX() + 14;
            $neededCharWidth = max(13.0, round(($pixelWidth - 5) / 7.2, 1));

            $colDimension = $sheet->getColumnDimension($colLetter);
            $currentWidth = $colDimension->getWidth();
            if ($currentWidth < $neededCharWidth) {
                $colDimension->setAutoSize(false);
                $colDimension->setWidth($neededCharWidth);
            }
        }
    }
}
