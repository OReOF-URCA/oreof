<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Export;

use App\Entity\CampagneCollecte;
use App\Service\Export\ExportBranding;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Service\ProjectDirProvider;
use Davidannebicque\HtmlToSpreadsheetBundle\Html\AttributeValidator;
use Davidannebicque\HtmlToSpreadsheetBundle\Html\HtmlTableInterpreter;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Response\ExcelResponseFactory;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\SpreadsheetRenderer;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Styler\SheetStyler;
use Davidannebicque\HtmlToSpreadsheetBundle\Spreadsheet\Styler\StyleRegistry;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class OreofSpreadsheetRendererTest extends TestCase
{
    private OreofSpreadsheetRenderer $renderer;

    public function testStandardRenderAddsDualLogosBannerAboutSheetAndResetsActiveSheet(): void
    {
        $spreadsheet = $this->renderer->createFromTemplate(
            'admin/pilotage/export_parcours_excel.html.twig',
            [
                'sheet_title' => 'Descriptifs',
                'extra_headers' => ['Texte auto', 'Texte manuel'],
                'last_col' => 'H',
                'rows' => [
                    [
                        'id_parcours' => 42,
                        'composante' => 'IUT',
                        'type_diplome' => 'BUT',
                        'formation' => 'BUT - MMI',
                        'parcours' => 'Créa',
                        'ville' => 'Troyes',
                        'extra' => ['Auto', 'Manuel'],
                    ],
                ],
            ],
            [
                'official' => false,
                'title' => 'Descriptifs des parcours',
                'campagne' => '2027-2028',
                'bannerBottomRow' => 2,
            ],
        );

        self::assertSame(2, $spreadsheet->getSheetCount());
        self::assertSame(0, $spreadsheet->getActiveSheetIndex());
        self::assertNotNull($spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE));

        $sheet = $spreadsheet->getSheet(0);
        self::assertSame('Descriptifs des parcours', $sheet->getCell('C1')->getValue());
        self::assertStringContainsString('ORéOF', (string)$sheet->getCell('A2')->getValue());

        // Le fond Slate #F8FAFC doit couvrir tout le bandeau, y compris les cellules fusionnées
        self::assertSame('F8FAFC', $sheet->getStyle('C1')->getFill()->getStartColor()->getRGB());
        self::assertSame('F8FAFC', $sheet->getStyle('H2')->getFill()->getStartColor()->getRGB());

        // Bordure basse Cuivre sur toute la largeur du bandeau
        $bottomBorder = $sheet->getStyle('H2')->getBorders()->getBottom();
        self::assertSame(Border::BORDER_MEDIUM, $bottomBorder->getBorderStyle());
        self::assertSame('CC6600', $bottomBorder->getColor()->getRGB());

        // 2 logos (URCA en A1, ORéOF en B1) + largeurs adaptées
        $drawings = $sheet->getDrawingCollection();
        self::assertCount(2, $drawings);
        self::assertInstanceOf(BaseDrawing::class, $drawings[0]);
        self::assertInstanceOf(BaseDrawing::class, $drawings[1]);
        self::assertSame('A1', $drawings[0]->getCoordinates());
        self::assertSame('B1', $drawings[1]->getCoordinates());
        self::assertGreaterThanOrEqual(13.0, $sheet->getColumnDimension('A')->getWidth());
        self::assertGreaterThanOrEqual(13.0, $sheet->getColumnDimension('B')->getWidth());
    }

    public function testOfficialRenderUsesOnlyUniversityLogoAndOmitsAboutSheet(): void
    {
        $campagne = (new CampagneCollecte())->setLibelle('2027-2028')->setAnnee(2027);

        $spreadsheet = $this->renderer->createFromTemplate(
            'offre_v2/export/plateforme_ec.html.twig',
            [
                'titre_annexe' => 'Annexe – eCandidat – formations proposées pour 2027-2028',
                'nom_onglet' => 'eCandidat',
                'type_diplome' => null,
                'campagne' => $campagne,
                'date_generation' => new \DateTimeImmutable('2026-11-30 15:00:00'),
                'annee_n' => '2027-2028',
                'annee_n_1' => '2026-2027',
                'rows' => [],
            ],
            [
                'title' => 'Annexe – eCandidat – formations proposées pour 2027-2028',
                'campagne' => $campagne,
                'bannerBottomRow' => 2,
            ],
        );

        self::assertSame(1, $spreadsheet->getSheetCount());
        self::assertNull($spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE));

        $sheet = $spreadsheet->getSheet(0);
        self::assertSame('Annexe – eCandidat – formations proposées pour 2027-2028', $sheet->getCell('B1')->getValue());
        $subtitle = (string)$sheet->getCell('A2')->getValue();
        self::assertStringContainsString(ExportBranding::INSTITUTION_NAME, $subtitle);
        self::assertStringContainsString('Campagne 2027-2028', $subtitle);
        self::assertStringNotContainsString('ORéOF', $subtitle);

        // Bordure basse Indigo sur le profil officiel
        $bottomBorder = $sheet->getStyle('N2')->getBorders()->getBottom();
        self::assertSame(Border::BORDER_MEDIUM, $bottomBorder->getBorderStyle());
        self::assertSame('1E1B4B', $bottomBorder->getColor()->getRGB());

        // Un seul logo (URCA en A1)
        $drawings = $sheet->getDrawingCollection();
        self::assertCount(1, $drawings);
        self::assertSame('A1', $drawings[0]->getCoordinates());
    }

    protected function setUp(): void
    {
        $projectDir = dirname(__DIR__, 4);
        $twig = new Environment(new FilesystemLoader($projectDir . '/templates'), [
            'strict_variables' => true,
        ]);
        $interpreter = new HtmlTableInterpreter(
            new SheetStyler(new StyleRegistry()),
            new AttributeValidator(true),
        );
        $baseRenderer = new SpreadsheetRenderer($twig, $interpreter, new ExcelResponseFactory());
        $branding = new ExportBranding(new ProjectDirProvider($projectDir));

        $this->renderer = new OreofSpreadsheetRenderer($baseRenderer, new ExcelResponseFactory(), $branding);
    }
}
