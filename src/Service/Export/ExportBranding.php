<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Entity\Etablissement;
use App\Repository\EtablissementRepository;
use App\Service\ProjectDirProvider;
use DateTimeImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class ExportBranding
{
    public const string ABOUT_SHEET_TITLE = 'À propos';
    public const string APP_NAME = 'ORéOF';
    public const string APP_TAGLINE = "Outil de Réflexion et d'Évolution de l'Offre de Formation";
    public const string INSTITUTION_NAME = 'Université de Reims Champagne-Ardenne';
    public const string INSTITUTION_SHORT = 'URCA';
    public const string DEFAULT_INSTITUTION_LOGO = 'images/logo_urca.png';

    public const string COLOR_INDIGO_DARK = '#1E1B4B';
    public const string COLOR_INDIGO_UI = '#4F46E5';
    public const string COLOR_COPPER = '#CC6600';
    public const string COLOR_SLATE_BG = '#F8FAFC';
    public const string COLOR_SLATE_ALT = '#F1F5F9';
    public const string COLOR_SLATE_BORDER = '#CBD5E1';
    public const string COLOR_TEXT_MAIN = '#1F2937';
    public const string COLOR_TEXT_MUTED = '#64748B';
    public const string COLOR_SUCCESS_BG = '#DCFCE7';
    public const string COLOR_SUCCESS_TEXT = '#166534';
    public const string COLOR_WARNING_BG = '#FEF3C7';
    public const string COLOR_WARNING_TEXT = '#92400E';

    public function __construct(
        private readonly ProjectDirProvider       $projectDirProvider,
        private readonly ?EtablissementRepository $etablissementRepository = null,
    )
    {
    }

    public function getUniversityLogoBase64(?Etablissement $etablissement = null): string
    {
        return $this->encodeFileBase64($this->getUniversityLogoPath($etablissement));
    }

    public function encodeFileBase64(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            return '';
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return '';
        }

        return base64_encode($content);
    }

    public function getUniversityLogoPath(?Etablissement $etablissement = null): string
    {
        $etab = $etablissement ?? $this->resolveEtablissement();
        $logo = trim((string)($etab?->getLogo() ?? ''));
        $publicDir = $this->getPublicDir();

        if ($logo !== '' && !str_contains($logo, '..')) {
            $relative = ltrim($logo, '/');
            $basename = basename($relative);
            $candidates = [
                $publicDir . '/' . $relative,
                $publicDir . '/uploads/logos/' . $basename,
                $publicDir . '/images/' . $basename,
            ];

            foreach ($candidates as $candidate) {
                if (is_file($candidate) && is_readable($candidate)) {
                    return $candidate;
                }
            }
        }

        return $publicDir . '/' . self::DEFAULT_INSTITUTION_LOGO;
    }

    private function resolveEtablissement(): ?Etablissement
    {
        return $this->etablissementRepository?->findOneBy([]);
    }

    public function getPublicDir(): string
    {
        return rtrim($this->projectDirProvider->getProjectDir(), '/') . '/public';
    }

    public function getOreofLogoLightBase64(): string
    {
        return $this->encodeFileBase64($this->getOreofLogoLightPath());
    }

    public function getOreofLogoLightPath(): string
    {
        return $this->getPublicDir() . '/images/Logo/Logo_texte_fond_clair.svg';
    }

    public function getOreofIconBase64(): string
    {
        return $this->encodeFileBase64($this->getOreofIconPath());
    }

    public function getOreofIconPath(): string
    {
        return $this->getPublicDir() . '/images/Logo/Logo.svg';
    }

    public function getUniversityLogoDataUri(?Etablissement $etablissement = null): string
    {
        return $this->encodeFileDataUri($this->getUniversityLogoPath($etablissement));
    }

    public function encodeFileDataUri(string $path, ?string $mimeType = null): string
    {
        $base64 = $this->encodeFileBase64($path);
        if ($base64 === '') {
            return '';
        }

        $mime = $mimeType ?? $this->guessMimeType($path);

        return sprintf('data:%s;base64,%s', $mime, $base64);
    }

    private function guessMimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };
    }

    public function getOreofLogoLightDataUri(): string
    {
        return $this->encodeFileDataUri($this->getOreofLogoLightPath(), 'image/svg+xml');
    }

    public function getOreofIconDataUri(): string
    {
        return $this->encodeFileDataUri($this->getOreofIconPath(), 'image/svg+xml');
    }

    /**
     * Contexte injecté automatiquement dans Twig pour les exports (clé `xls_branding` / `oreof_branding`).
     *
     * @return array<string, mixed>
     */
    public function getTwigContext(bool $official = true): array
    {
        $etablissement = $this->resolveEtablissement();

        return [
            'official' => $official,
            'institution_name' => $this->getInstitutionName($etablissement),
            'institution_short' => $this->getInstitutionShort($etablissement),
            'app_name' => self::APP_NAME,
            'app_tagline' => self::APP_TAGLINE,
            'logo_urca_path' => $this->getUniversityLogoPath($etablissement),
            'logo_oreof_path' => $official ? '' : $this->getOreofExcelLogoPath(),
            'colors' => $this->getPalette($etablissement),
        ];
    }

    public function getInstitutionName(?Etablissement $etablissement = null): string
    {
        $etab = $etablissement ?? $this->resolveEtablissement();
        $libelle = trim((string)($etab?->getLibelle() ?? ''));

        return $libelle !== '' ? $libelle : self::INSTITUTION_NAME;
    }

    public function getInstitutionShort(?Etablissement $etablissement = null): string
    {
        $etab = $etablissement ?? $this->resolveEtablissement();
        $sigle = trim((string)($etab?->getSigle() ?? ''));
        if ($sigle !== '') {
            return $sigle;
        }

        $libelle = trim((string)($etab?->getLibelle() ?? ''));
        if ($libelle === '' || $libelle === self::INSTITUTION_NAME) {
            return self::INSTITUTION_SHORT;
        }

        return $libelle;
    }

    public function getOreofExcelLogoPath(): string
    {
        return $this->getPublicDir() . '/images/Logo/Logo_min.png';
    }

    /**
     * @return array{
     *     primary: string,
     *     primaryUi: string,
     *     accent: string,
     *     slateBg: string,
     *     slateAlt: string,
     *     border: string,
     *     text: string,
     *     muted: string,
     *     successBg: string,
     *     successText: string,
     *     warningBg: string,
     *     warningText: string
     * }
     */
    public function getPalette(?Etablissement $etablissement = null): array
    {
        $etab = $etablissement ?? $this->resolveEtablissement();

        return [
            'primary' => $this->getPrimaryColor($etab),
            'primaryUi' => $this->getPrimaryUiColor($etab),
            'accent' => $this->getAccentColor($etab),
            'slateBg' => self::COLOR_SLATE_BG,
            'slateAlt' => self::COLOR_SLATE_ALT,
            'border' => self::COLOR_SLATE_BORDER,
            'text' => self::COLOR_TEXT_MAIN,
            'muted' => self::COLOR_TEXT_MUTED,
            'successBg' => self::COLOR_SUCCESS_BG,
            'successText' => self::COLOR_SUCCESS_TEXT,
            'warningBg' => self::COLOR_WARNING_BG,
            'warningText' => self::COLOR_WARNING_TEXT,
        ];
    }

    public function getPrimaryColor(?Etablissement $etablissement = null): string
    {
        $etab = $etablissement ?? $this->resolveEtablissement();
        $color = $etab?->getCouleurPrimaire();

        return ($color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1)
            ? strtoupper($color)
            : self::COLOR_INDIGO_DARK;
    }

    public function getPrimaryUiColor(?Etablissement $etablissement = null): string
    {
        $primary = $this->getPrimaryColor($etablissement);
        if ($primary === self::COLOR_INDIGO_DARK) {
            return self::COLOR_INDIGO_UI;
        }

        $r = hexdec(substr($primary, 1, 2));
        $g = hexdec(substr($primary, 3, 2));
        $b = hexdec(substr($primary, 5, 2));

        // Éclaircit légèrement les couleurs très sombres pour les liens/bordures UI tout en conservant un fort contraste sur fond blanc.
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        if ($luminance >= 0.35) {
            return $primary;
        }

        $factor = 0.18;
        $uiR = (int)round($r + (255 - $r) * $factor);
        $uiG = (int)round($g + (255 - $g) * $factor);
        $uiB = (int)round($b + (255 - $b) * $factor);

        return sprintf('#%02X%02X%02X', $uiR, $uiG, $uiB);
    }

    public function getAccentColor(?Etablissement $etablissement = null): string
    {
        $etab = $etablissement ?? $this->resolveEtablissement();
        $color = $etab?->getCouleurAccent();

        return ($color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1)
            ? strtoupper($color)
            : self::COLOR_COPPER;
    }

    public function applyWorkbookMetadata(
        Spreadsheet $spreadsheet,
        string      $title,
        ?string     $subject = null,
        bool        $official = true,
    ): void
    {
        $institutionName = $this->getInstitutionName();
        $properties = $spreadsheet->getProperties();
        $properties->setCreator(
            $official
                ? $institutionName . ' — ' . self::APP_NAME
                : self::APP_NAME . ' — ' . $institutionName
        );
        $properties->setLastModifiedBy(self::APP_NAME);
        $properties->setCompany($institutionName);

        if ($title !== '') {
            $properties->setTitle($title);
        }

        if ($subject !== null && $subject !== '') {
            $properties->setSubject($subject);
        }
    }

    /**
     * Insère en tête d'une feuille Excel un bandeau de 3 lignes (logos, titre, sous-titre et bordure d'accent)
     * aligné sur le partiel Twig `templates/excel/_partials/_bandeau.html.twig`.
     */
    public function prependSheetBanner(
        Worksheet          $sheet,
        string             $title,
        bool               $official = false,
        ?string            $subtitle = null,
        ?string            $campagne = null,
        ?DateTimeInterface $dateGeneration = null,
    ): void
    {
        if ($sheet->getTitle() === self::ABOUT_SHEET_TITLE) {
            return;
        }

        $etablissement = $this->resolveEtablissement();
        $institutionName = $this->getInstitutionName($etablissement);
        $institutionShort = $this->getInstitutionShort($etablissement);
        $primaryColor = $this->getPrimaryColor($etablissement);
        $accentColor = $this->getAccentColor($etablissement);
        $dateGeneration ??= new DateTimeImmutable();

        foreach ($sheet->getDrawingCollection() as $existingDrawing) {
            if ($existingDrawing->getCoordinates() === 'A1' && str_starts_with($existingDrawing->getName(), 'Logo ')) {
                return;
            }
        }

        $lastColIndex = max(
            4,
            Coordinate::columnIndexFromString($sheet->getHighestDataColumn()),
            Coordinate::columnIndexFromString($sheet->getHighestColumn()),
        );
        $lastColLetter = Coordinate::stringFromColumnIndex($lastColIndex);

        $hasContent = $sheet->getHighestDataRow() > 0 || count($sheet->getMergeCells()) > 0;
        if ($hasContent) {
            foreach ($sheet->getDrawingCollection() as $existingDrawing) {
                $coords = $existingDrawing->getCoordinates();
                if ($coords !== '') {
                    [$colLetter, $rowNumber] = Coordinate::coordinateFromString($coords);
                    $existingDrawing->setCoordinates($colLetter . ((int)$rowNumber + 3));
                }
            }

            $sheet->insertNewRowBefore(1, 3);

            if ($sheet->getPageSetup()->isRowsToRepeatAtTopSet()) {
                [$repeatStart, $repeatEnd] = $sheet->getPageSetup()->getRowsToRepeatAtTop();
                $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($repeatStart + 3, $repeatEnd + 3);
            }
        }

        $sheet->getRowDimension(1)->setRowHeight(46);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getRowDimension(3)->setRowHeight(10);
        $sheet->setTopLeftCell('A1');

        $spacerStyle = $sheet->getStyle(sprintf('A3:%s3', $lastColLetter));
        $spacerStyle->getFill()->setFillType(Fill::FILL_NONE);
        $spacerStyle->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_NONE);

        $sheet->calculateColumnWidths();

        $institutionLogoPath = $this->getUniversityLogoPath($etablissement);
        $hasInstitutionLogo = is_file($institutionLogoPath);
        if ($hasInstitutionLogo) {
            $institutionDrawing = new Drawing();
            $institutionDrawing->setName('Logo ' . $institutionShort);
            $institutionDrawing->setPath($institutionLogoPath);
            $institutionDrawing->setCoordinates('A1');
            $institutionDrawing->setHeight(36);
            $institutionDrawing->setOffsetX(8);
            $institutionDrawing->setOffsetY(5);
            $institutionDrawing->setWorksheet($sheet);

            $this->ensureColumnWidthForImage($sheet, 'A', $institutionLogoPath, 36, 8);
        }

        $oreofPath = $official ? '' : $this->getOreofExcelLogoPath();
        $hasOreofLogo = $oreofPath !== '' && is_file($oreofPath);
        if ($hasOreofLogo) {
            $oreofDrawing = new Drawing();
            $oreofDrawing->setName('Logo ORéOF');
            $oreofDrawing->setPath($oreofPath);
            $oreofDrawing->setCoordinates('B1');
            $oreofDrawing->setHeight(28);
            $oreofDrawing->setOffsetX(10);
            $oreofDrawing->setOffsetY(9);
            $oreofDrawing->setWorksheet($sheet);

            $this->ensureColumnWidthForImage($sheet, 'B', $oreofPath, 28, 10);
        }

        $titleStartCol = match (true) {
            $hasInstitutionLogo && $hasOreofLogo => 'C',
            $hasInstitutionLogo => 'B',
            default => 'A',
        };
        $titleRange = sprintf('%s1:%s1', $titleStartCol, $lastColLetter);
        if ($titleStartCol !== $lastColLetter) {
            $sheet->mergeCells($titleRange);
        }
        $titleColor = $this->ensureContrastOnLight($primaryColor);
        $sheet->setCellValue($titleStartCol . '1', $title !== '' ? $title : 'Export ' . self::APP_NAME);
        $sheet->getStyle($titleRange)->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
                'color' => ['rgb' => ltrim($titleColor, '#')],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $subtitleParts = $official
            ? array_values(array_filter([
                $institutionName,
                $campagne !== null && trim($campagne) !== '' ? 'Campagne ' . trim($campagne) : null,
                'Document généré le ' . $dateGeneration->format('d/m/Y à H:i'),
            ]))
            : array_values(array_filter([
                self::APP_NAME,
                $institutionShort,
                $campagne !== null && trim($campagne) !== '' ? 'Campagne ' . trim($campagne) : null,
                $subtitle !== null && trim($subtitle) !== '' ? trim($subtitle) : null,
                'Généré le ' . $dateGeneration->format('d/m/Y à H:i'),
            ]));

        $subtitleRange = sprintf('A2:%s2', $lastColLetter);
        $sheet->mergeCells($subtitleRange);
        $sheet->setCellValue('A2', implode($official ? ' — ' : ' • ', $subtitleParts));
        $sheet->getStyle($subtitleRange)->applyFromArray([
            'font' => [
                'italic' => true,
                'size' => 9,
                'color' => ['rgb' => ltrim(self::COLOR_TEXT_MUTED, '#')],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getStyle(sprintf('A1:%s2', $lastColLetter))->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB(ltrim(self::COLOR_SLATE_BG, '#'));
        $this->applyBottomAccentBorder($sheet, $subtitleRange, $official ? $primaryColor : $accentColor);
    }

    private function ensureContrastOnLight(string $hexColor): string
    {
        $r = hexdec(substr($hexColor, 1, 2));
        $g = hexdec(substr($hexColor, 3, 2));
        $b = hexdec(substr($hexColor, 5, 2));

        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.45 ? self::COLOR_INDIGO_DARK : $hexColor;
    }

    private function ensureColumnWidthForImage(
        Worksheet $sheet,
        string    $colLetter,
        string    $imagePath,
        int       $targetHeight,
        int       $offsetX,
    ): void
    {
        $imageSize = @getimagesize($imagePath);
        $scaledWidth = ($imageSize !== false && $imageSize[1] > 0)
            ? (int)round($targetHeight * $imageSize[0] / $imageSize[1])
            : 60;
        $pixelWidth = max(60, $scaledWidth) + $offsetX + 14;
        $neededCharWidth = max(14.0, round(($pixelWidth - 5) / 7.2, 1));

        $colDimension = $sheet->getColumnDimension($colLetter);
        if ($colDimension->getWidth() < $neededCharWidth) {
            $colDimension->setAutoSize(false);
            $colDimension->setWidth($neededCharWidth);
        }
    }

    /**
     * Ajoute un onglet « À propos » en fin de classeur pour contextualiser tout export Excel non officiel.
     *
     * @param list<array{title: string, rows: int}>|null $dataSheetsSummary
     */
    public function appendAboutSheet(
        Spreadsheet        $spreadsheet,
        string             $title,
        ?string            $subtitle = null,
        ?string            $campagne = null,
        ?DateTimeInterface $dateGeneration = null,
        ?string            $aboutNotes = null,
        ?array             $dataSheetsSummary = null,
    ): void
    {
        if ($spreadsheet->getSheetByName(self::ABOUT_SHEET_TITLE) !== null) {
            return;
        }

        $etablissement = $this->resolveEtablissement();
        $institutionName = $this->getInstitutionName($etablissement);
        $institutionShort = $this->getInstitutionShort($etablissement);
        $primaryColor = $this->getPrimaryColor($etablissement);
        $accentColor = $this->getAccentColor($etablissement);

        $dateGeneration ??= new DateTimeImmutable();

        if ($dataSheetsSummary === null) {
            $dataSheetsSummary = [];
            foreach ($spreadsheet->getAllSheets() as $existingSheet) {
                $dataSheetsSummary[] = [
                    'title' => $existingSheet->getTitle(),
                    'rows' => $existingSheet->getHighestDataRow(),
                ];
            }
        }

        $aboutSheet = new Worksheet($spreadsheet, self::ABOUT_SHEET_TITLE);
        $spreadsheet->addSheet($aboutSheet);

        $aboutSheet->setShowGridLines(false);
        $aboutSheet->getTabColor()->setRGB(ltrim($accentColor, '#'));
        $aboutSheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $aboutSheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $aboutSheet->getPageSetup()->setFitToWidth(1);
        $aboutSheet->getPageSetup()->setFitToHeight(0);

        $aboutSheet->getColumnDimension('A')->setWidth(28);
        $aboutSheet->getColumnDimension('B')->setWidth(22);
        $aboutSheet->getColumnDimension('C')->setWidth(24);
        $aboutSheet->getColumnDimension('D')->setWidth(36);

        // Bandeau d'identification (Lignes 1-2)
        $aboutSheet->getRowDimension(1)->setRowHeight(46);
        $aboutSheet->getRowDimension(2)->setRowHeight(20);
        $aboutSheet->getRowDimension(3)->setRowHeight(10);

        $institutionLogoPath = $this->getUniversityLogoPath($etablissement);
        if (is_file($institutionLogoPath)) {
            $institutionDrawing = new Drawing();
            $institutionDrawing->setName('Logo ' . $institutionShort);
            $institutionDrawing->setPath($institutionLogoPath);
            $institutionDrawing->setCoordinates('A1');
            $institutionDrawing->setHeight(36);
            $institutionDrawing->setOffsetX(8);
            $institutionDrawing->setOffsetY(6);
            $institutionDrawing->setWorksheet($aboutSheet);
        }

        $oreofPath = $this->getOreofExcelLogoPath();
        if (is_file($oreofPath)) {
            $oreofDrawing = new Drawing();
            $oreofDrawing->setName('Logo ORéOF');
            $oreofDrawing->setPath($oreofPath);
            $oreofDrawing->setCoordinates('B1');
            $oreofDrawing->setHeight(28);
            $oreofDrawing->setOffsetX(10);
            $oreofDrawing->setOffsetY(10);
            $oreofDrawing->setWorksheet($aboutSheet);
        }

        $aboutSheet->mergeCells('C1:D1');
        $aboutSheet->setCellValue('C1', self::APP_NAME . " — Fiche d'identification de l'export");
        $aboutSheet->getStyle('C1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
                'color' => ['rgb' => ltrim($primaryColor, '#')],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $aboutSheet->mergeCells('A2:D2');
        $aboutSheet->setCellValue('A2', self::APP_TAGLINE . ' • ' . $institutionName);
        $aboutSheet->getStyle('A2')->applyFromArray([
            'font' => [
                'italic' => true,
                'size' => 9,
                'color' => ['rgb' => ltrim(self::COLOR_TEXT_MUTED, '#')],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $aboutSheet->getStyle('A1:D2')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB(ltrim(self::COLOR_SLATE_BG, '#'));
        $this->applyBottomAccentBorder($aboutSheet, 'A2:D2', $accentColor);

        // En-tête du tableau de métadonnées (Ligne 4)
        $aboutSheet->getRowDimension(4)->setRowHeight(22);
        $aboutSheet->setCellValue('A4', 'Propriété');
        $aboutSheet->mergeCells('B4:D4');
        $aboutSheet->setCellValue('B4', 'Information');
        $aboutSheet->getStyle('A4:D4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ltrim($primaryColor, '#')],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => ltrim($primaryColor, '#')],
                ],
            ],
        ]);

        $sheetsLabel = implode(', ', array_map(
            static fn(array $info): string => sprintf('%s (%d lignes)', $info['title'], $info['rows']),
            $dataSheetsSummary
        ));

        $entries = [
            ['Document', $title !== '' ? $title : 'Export ' . self::APP_NAME],
        ];
        if ($subtitle !== null && trim($subtitle) !== '') {
            $entries[] = ['Périmètre / Sous-titre', trim($subtitle)];
        }
        $institutionLabel = $institutionShort !== $institutionName
            ? $institutionName . ' (' . $institutionShort . ')'
            : $institutionName;
        $entries[] = ['Établissement', $institutionLabel];
        $entries[] = ['Application source', self::APP_NAME . ' — ' . self::APP_TAGLINE];
        if ($campagne !== null && trim($campagne) !== '') {
            $entries[] = ['Campagne de collecte', trim($campagne)];
        }
        if ($sheetsLabel !== '') {
            $entries[] = ['Onglet(s) de données', $sheetsLabel];
        }
        $entries[] = ['Date de génération', $dateGeneration->format('d/m/Y à H:i')];
        $entries[] = ['Statut du document', 'Export de travail / pilotage (non officiel)'];
        $entries[] = [
            'Notes / Avertissement',
            $aboutNotes ?? "Document extrait automatiquement depuis ORéOF. Les données reflètent l'état de la base au moment de l'export.",
        ];

        $row = 5;
        foreach ($entries as $idx => [$label, $value]) {
            $aboutSheet->mergeCells(sprintf('B%d:D%d', $row, $row));
            $aboutSheet->setCellValue('A' . $row, $label);
            $aboutSheet->setCellValue('B' . $row, $value);

            $bgColor = $idx % 2 === 1 ? ltrim(self::COLOR_SLATE_BG, '#') : 'FFFFFF';
            $aboutSheet->getStyle(sprintf('A%d:D%d', $row, $row))->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $bgColor],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => ltrim(self::COLOR_SLATE_BORDER, '#')],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ]);

            $aboutSheet->getStyle('A' . $row)->getFont()
                ->setBold(true)
                ->setColor(new Color(ltrim($primaryColor, '#')));
            $aboutSheet->getStyle('B' . $row)->getFont()
                ->setColor(new Color(ltrim(self::COLOR_TEXT_MAIN, '#')));

            $rowHeight = mb_strlen($value) > 75 ? 32 : 20;
            $aboutSheet->getRowDimension($row)->setRowHeight($rowHeight);
            $row++;
        }

        $this->applyPrintHeaderFooter($aboutSheet, $title, false, false);
    }

    public function applyBottomAccentBorder(
        Worksheet $sheet,
        string    $range,
        string    $hexColor = self::COLOR_COPPER,
    ): void
    {
        $sheet->getStyle($range)->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_MEDIUM)
            ->getColor()->setRGB(ltrim($hexColor, '#'));
    }

    public function applyPrintHeaderFooter(
        Worksheet $sheet,
        string    $title,
        bool      $official = true,
        bool      $preserveCustomFooter = false,
    ): void
    {
        $etablissement = $this->resolveEtablissement();
        $institutionName = $this->getInstitutionName($etablissement);
        $institutionShort = $this->getInstitutionShort($etablissement);
        $headerFooter = $sheet->getHeaderFooter();

        $header = $official
            ? '&L&B' . $institutionName . '&R&D'
            : '&C&HDocument généré depuis ' . self::APP_NAME . ' • ' . $institutionShort;

        if (!$preserveCustomFooter || trim($headerFooter->getOddHeader()) === '') {
            $headerFooter->setOddHeader($header);
            $headerFooter->setEvenHeader($header);
        }

        $footerTitle = $title !== '' ? $title : self::APP_NAME;
        $footer = '&L&B' . $footerTitle . '&RPage &P sur &N';

        if (!$preserveCustomFooter || trim($headerFooter->getOddFooter()) === '') {
            $headerFooter->setOddFooter($footer);
            $headerFooter->setEvenFooter($footer);
        }
    }
}
