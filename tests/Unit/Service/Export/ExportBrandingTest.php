<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Export;

use App\Entity\Etablissement;
use App\Repository\EtablissementRepository;
use App\Service\Export\ExportBranding;
use App\Service\ProjectDirProvider;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ExportBrandingTest extends TestCase
{
    private ExportBranding $branding;

    public function testAssetPathsAndDataUrisResolveRealFiles(): void
    {
        self::assertFileExists($this->branding->getUniversityLogoPath());
        self::assertFileExists($this->branding->getOreofLogoLightPath());
        self::assertFileExists($this->branding->getOreofIconPath());
        self::assertFileExists($this->branding->getOreofExcelLogoPath());

        self::assertStringStartsWith('data:image/png;base64,', $this->branding->getUniversityLogoDataUri());
        self::assertStringStartsWith('data:image/svg+xml;base64,', $this->branding->getOreofLogoLightDataUri());
        self::assertStringStartsWith('data:image/svg+xml;base64,', $this->branding->getOreofIconDataUri());
    }

    public function testGetTwigContextHandlesStandardAndOfficialProfiles(): void
    {
        $default = $this->branding->getTwigContext();
        self::assertTrue($default['official']);
        self::assertSame(ExportBranding::INSTITUTION_NAME, $default['institution_name']);
        self::assertSame(ExportBranding::INSTITUTION_SHORT, $default['institution_short']);
        self::assertSame($this->branding->getUniversityLogoPath(), $default['logo_urca_path']);
        self::assertSame('', $default['logo_oreof_path']);

        $standard = $this->branding->getTwigContext(false);
        self::assertFalse($standard['official']);
        self::assertSame($this->branding->getUniversityLogoPath(), $standard['logo_urca_path']);
        self::assertSame($this->branding->getOreofExcelLogoPath(), $standard['logo_oreof_path']);
        self::assertSame(ExportBranding::COLOR_INDIGO_DARK, $standard['colors']['primary']);
        self::assertSame(ExportBranding::COLOR_COPPER, $standard['colors']['accent']);

        $official = $this->branding->getTwigContext(true);
        self::assertTrue($official['official']);
        self::assertSame($this->branding->getUniversityLogoPath(), $official['logo_urca_path']);
        self::assertSame('', $official['logo_oreof_path']);
    }

    public function testApplyWorkbookMetadataSetsExpectedProperties(): void
    {
        $defaultSpreadsheet = new Spreadsheet();
        $this->branding->applyWorkbookMetadata($defaultSpreadsheet, 'Annexe défaut');
        self::assertStringStartsWith(ExportBranding::INSTITUTION_NAME, $defaultSpreadsheet->getProperties()->getCreator());

        $spreadsheet = new Spreadsheet();
        $this->branding->applyWorkbookMetadata($spreadsheet, 'Mon export', 'Sous-titre', false);

        self::assertSame('Mon export', $spreadsheet->getProperties()->getTitle());
        self::assertSame('Sous-titre', $spreadsheet->getProperties()->getSubject());
        self::assertStringStartsWith('ORéOF', $spreadsheet->getProperties()->getCreator());

        $officialSpreadsheet = new Spreadsheet();
        $this->branding->applyWorkbookMetadata($officialSpreadsheet, 'Annexe CA', null, true);
        self::assertStringStartsWith(ExportBranding::INSTITUTION_NAME, $officialSpreadsheet->getProperties()->getCreator());
    }

    public function testApplyPrintHeaderFooterPreservesCustomFooterWhenRequested(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->getHeaderFooter()->setOddFooter('&L&BValidé en CFVU&R&P / &N');
        $sheet->getHeaderFooter()->setOddHeader('&CEn-tête CFVU');

        $this->branding->applyPrintHeaderFooter($sheet, 'Annexe MCCC', true, true);

        self::assertSame('&L&BValidé en CFVU&R&P / &N', $sheet->getHeaderFooter()->getOddFooter());
        self::assertSame('&CEn-tête CFVU', $sheet->getHeaderFooter()->getOddHeader());

        // Sans footer personnalisé et sans argument $official, le footer officiel URCA est injecté par défaut
        $emptySheet = new Worksheet($spreadsheet, 'Vide');
        $spreadsheet->addSheet($emptySheet);
        $this->branding->applyPrintHeaderFooter($emptySheet, 'Annexe CA');

        self::assertStringContainsString(ExportBranding::INSTITUTION_NAME, $emptySheet->getHeaderFooter()->getOddHeader());
        self::assertStringNotContainsString('ORéOF', $emptySheet->getHeaderFooter()->getOddHeader());
        self::assertStringContainsString('Annexe CA', $emptySheet->getHeaderFooter()->getOddFooter());
    }

    public function testAppendAboutSheetCreatesContextualizedSheetOnce(): void
    {
        $spreadsheet = new Spreadsheet();
        $dataSheet = $spreadsheet->getActiveSheet();
        $dataSheet->setTitle('Parcours');
        $dataSheet->setCellValue('A1', 'Col 1');
        $dataSheet->setCellValue('A2', 'Val 1');

        $date = new \DateTimeImmutable('2026-11-30 14:30:00');
        $this->branding->appendAboutSheet(
            spreadsheet: $spreadsheet,
            title: 'Export des parcours',
            subtitle: 'Périmètre test',
            campagne: '2027-2028',
            dateGeneration: $date,
        );
        // Appel idempotent
        $this->branding->appendAboutSheet($spreadsheet, 'Export des parcours');

        self::assertSame(2, $spreadsheet->getSheetCount());
        $aboutSheet = $spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE);
        self::assertNotNull($aboutSheet);
        self::assertFalse($aboutSheet->getShowGridLines());
        self::assertSame('CC6600', $aboutSheet->getTabColor()->getRGB());

        $drawings = $aboutSheet->getDrawingCollection();
        self::assertCount(2, $drawings);
        self::assertInstanceOf(Drawing::class, $drawings[0]);
        self::assertSame('A1', $drawings[0]->getCoordinates());
        self::assertInstanceOf(Drawing::class, $drawings[1]);
        self::assertSame('B1', $drawings[1]->getCoordinates());

        $values = $aboutSheet->toArray();
        $flat = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('Export des parcours', $flat);
        self::assertStringContainsString('2027-2028', $flat);
        self::assertStringContainsString('30/11/2026 à 14:30', $flat);
        self::assertStringContainsString('Parcours (2 lignes)', $flat);
    }

    public function testFallsBackToUrcaDefaultsWhenRepositoryReturnsNull(): void
    {
        $repo = $this->createStub(EtablissementRepository::class);
        $repo->method('findOneBy')->willReturn(null);

        $branding = new ExportBranding(new ProjectDirProvider(dirname(__DIR__, 4)), $repo);

        self::assertSame(ExportBranding::INSTITUTION_NAME, $branding->getInstitutionName());
        self::assertSame(ExportBranding::INSTITUTION_SHORT, $branding->getInstitutionShort());
        self::assertSame($this->branding->getUniversityLogoPath(), $branding->getUniversityLogoPath());
    }

    public function testUsesEtablissementMetadataAndUploadedLogoWhenConfigured(): void
    {
        $realProjectDir = dirname(__DIR__, 4);
        $tmpProjectDir = sys_get_temp_dir() . '/oreof_branding_test_' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->mkdir([
            $tmpProjectDir . '/public/uploads/logos',
            $tmpProjectDir . '/public/images/Logo',
        ]);
        $filesystem->copy($realProjectDir . '/public/images/logo_urca.png', $tmpProjectDir . '/public/images/logo_urca.png');
        $filesystem->copy($realProjectDir . '/public/images/Logo/Logo_min.png', $tmpProjectDir . '/public/images/Logo/Logo_min.png');

        $customLogoPath = $tmpProjectDir . '/public/uploads/logos/univ_test.jpg';
        $img = imagecreatetruecolor(2, 2);
        self::assertNotFalse($img);
        imagejpeg($img, $customLogoPath);
        unset($img);

        try {
            $etablissement = (new Etablissement())
                ->setLibelle('Université de Test')
                ->setSigle('UTEST')
                ->setLogo('univ_test.jpg')
                ->setCouleurPrimaire('#123456')
                ->setCouleurAccent('#ABCDEF');

            $repo = $this->createStub(EtablissementRepository::class);
            $repo->method('findOneBy')->willReturn($etablissement);

            $branding = new ExportBranding(new ProjectDirProvider($tmpProjectDir), $repo);

            self::assertSame('Université de Test', $branding->getInstitutionName());
            self::assertSame('UTEST', $branding->getInstitutionShort());
            self::assertSame('#123456', $branding->getPrimaryColor());
            self::assertSame('#3D5974', $branding->getPrimaryUiColor());
            self::assertSame('#ABCDEF', $branding->getAccentColor());
            self::assertSame($customLogoPath, $branding->getUniversityLogoPath());
            self::assertStringStartsWith('data:image/jpeg;base64,', $branding->getUniversityLogoDataUri());

            $twigContext = $branding->getTwigContext(false);
            self::assertSame('Université de Test', $twigContext['institution_name']);
            self::assertSame('UTEST', $twigContext['institution_short']);
            self::assertSame($customLogoPath, $twigContext['logo_urca_path']);
            self::assertSame('#123456', $twigContext['colors']['primary']);
            self::assertSame('#3D5974', $twigContext['colors']['primaryUi']);
            self::assertSame('#ABCDEF', $twigContext['colors']['accent']);

            $etabClair = (new Etablissement())->setCouleurPrimaire('#2563EB');
            self::assertSame('#2563EB', $branding->getPrimaryUiColor($etabClair));

            $spreadsheet = new Spreadsheet();
            $branding->applyWorkbookMetadata($spreadsheet, 'Export Test', null, true);
            self::assertSame('Université de Test — ORéOF', $spreadsheet->getProperties()->getCreator());
            self::assertSame('Université de Test', $spreadsheet->getProperties()->getCompany());

            $sheet = $spreadsheet->getActiveSheet();
            $branding->applyPrintHeaderFooter($sheet, 'Tableau', false);
            self::assertStringContainsString('ORéOF • UTEST', $sheet->getHeaderFooter()->getOddHeader());

            $branding->appendAboutSheet($spreadsheet, 'Export Test');
            $aboutSheet = $spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE);
            self::assertNotNull($aboutSheet);
            self::assertSame('ABCDEF', $aboutSheet->getTabColor()->getRGB());
            self::assertSame('123456', $aboutSheet->getStyle('A4')->getFill()->getStartColor()->getRGB());
            $drawings = $aboutSheet->getDrawingCollection();
            self::assertInstanceOf(Drawing::class, $drawings[0]);
            self::assertSame('Logo UTEST', $drawings[0]->getName());
            self::assertSame($customLogoPath, $drawings[0]->getPath());

            $flat = json_encode($aboutSheet->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            self::assertStringContainsString('Université de Test (UTEST)', $flat);

            // Sécurité : chemin contenant ".." et couleur invalide ignorés -> fallback sur défauts
            $etablissement->setLogo('../secret.png');
            $etablissement->setCouleurPrimaire('invalid');
            self::assertSame($tmpProjectDir . '/public/images/logo_urca.png', $branding->getUniversityLogoPath());
            self::assertSame(ExportBranding::COLOR_INDIGO_DARK, $branding->getPrimaryColor());
            self::assertSame(ExportBranding::COLOR_INDIGO_UI, $branding->getPrimaryUiColor());

            // Autre établissement sans sigle renseigné : ne doit pas fuiter "URCA"
            $etabSansSigle = (new Etablissement())->setLibelle('Université Sans Sigle');
            self::assertSame('Université Sans Sigle', $branding->getInstitutionShort($etabSansSigle));

            $spreadsheet2 = new Spreadsheet();
            $repoSansSigle = $this->createStub(EtablissementRepository::class);
            $repoSansSigle->method('findOneBy')->willReturn($etabSansSigle);
            $brandingSansSigle = new ExportBranding(new ProjectDirProvider($tmpProjectDir), $repoSansSigle);
            $brandingSansSigle->appendAboutSheet($spreadsheet2, 'Export Sans Sigle');
            $about2 = $spreadsheet2->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE);
            self::assertNotNull($about2);
            $flat2 = json_encode($about2->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            self::assertStringContainsString('Université Sans Sigle', $flat2);
            self::assertStringNotContainsString('URCA', $flat2);
        } finally {
            $filesystem->remove($tmpProjectDir);
        }
    }

    public function testPrependSheetBannerShiftsCarifTemplateAndAddsDualLogos(): void
    {
        $carifTemplate = dirname(__DIR__, 4) . '/public/modeles/export_carif.xlsx';
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($carifTemplate);
        $sheet = $spreadsheet->getSheet(0);

        $date = new \DateTimeImmutable('2026-12-01 11:30:00');
        $this->branding->prependSheetBanner($sheet, 'CARIF - 01-12-2026', false, dateGeneration: $date);
        // Vérifie l'idempotence
        $this->branding->prependSheetBanner($sheet, 'CARIF - 01-12-2026', false, dateGeneration: $date);

        self::assertSame('A1', $sheet->getTopLeftCell());
        self::assertSame('CARIF - 01-12-2026', $sheet->getCell('C1')->getValue());
        self::assertSame('ORéOF • URCA • Généré le 01/12/2026 à 11:30', $sheet->getCell('A2')->getValue());
        self::assertSame('Composante*', $sheet->getCell('A4')->getValue());
        self::assertSame(201.75, $sheet->getRowDimension(4)->getRowHeight());
        self::assertSame(46.0, $sheet->getRowDimension(1)->getRowHeight());
        self::assertSame(10.0, $sheet->getRowDimension(3)->getRowHeight());
        self::assertSame('F8FAFC', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
        self::assertSame('1E1B4B', $sheet->getStyle('C1')->getFont()->getColor()->getRGB());
        self::assertSame('CC6600', $sheet->getStyle('A2')->getBorders()->getBottom()->getColor()->getRGB());

        $drawings = $sheet->getDrawingCollection();
        self::assertCount(2, $drawings);
        self::assertInstanceOf(Drawing::class, $drawings[0]);
        self::assertSame('A1', $drawings[0]->getCoordinates());
        self::assertInstanceOf(Drawing::class, $drawings[1]);
        self::assertSame('B1', $drawings[1]->getCoordinates());
    }

    public function testPrependSheetBannerProtectsTitleContrastWhenPrimaryColorIsTooLight(): void
    {
        $etabClair = (new Etablissement())
            ->setLibelle('Université Claire')
            ->setCouleurPrimaire('#FFFFFF');
        $repo = $this->createStub(EtablissementRepository::class);
        $repo->method('findOneBy')->willReturn($etabClair);

        $branding = new ExportBranding(new ProjectDirProvider(dirname(__DIR__, 4)), $repo);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Col');

        $branding->prependSheetBanner($sheet, 'Titre contrasté', false);

        self::assertSame('1E1B4B', $sheet->getStyle('C1')->getFont()->getColor()->getRGB());
    }

    protected function setUp(): void
    {
        $projectDir = dirname(__DIR__, 4);
        $this->branding = new ExportBranding(new ProjectDirProvider($projectDir));
    }
}
