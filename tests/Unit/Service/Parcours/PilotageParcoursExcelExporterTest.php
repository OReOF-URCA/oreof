<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Parcours;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Entity\Ville;
use App\Service\Export\ExportBranding;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Service\Parcours\PilotageParcoursExcelExporter;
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

class PilotageParcoursExcelExporterTest extends TestCase
{
    public function testExportDescriptifsGeneratesExpectedSpreadsheet(): void
    {
        $exporter = $this->createExporter();
        $campagne = (new CampagneCollecte())->setLibelle('2027-2028');

        $parcours1 = $this->createParcours(
            composante: 'UFR Sciences',
            typeDiplome: 'Master',
            mention: 'Informatique',
            parcoursLibelle: 'IA & Data',
            villeLibelle: 'Reims',
            auto: 'Parcours non ouvert',
            manuel: '<div><!--block-->Accueil&nbsp;spécifique</div>',
            id: 101,
        );

        $parcours2 = $this->createParcours(
            composante: 'IUT',
            typeDiplome: 'BUT',
            mention: 'MMI',
            parcoursLibelle: 'Création numérique',
            villeLibelle: null,
            formationVilleLibelle: 'Troyes',
            auto: null,
            manuel: null,
            id: 202,
        );

        $response = $exporter->exportDescriptifs([$parcours1, $parcours2], $campagne);
        $this->assertInstanceOf(StreamedResponse::class, $response);

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('export-descriptifs-parcours', (string)$response->headers->get('Content-Disposition'));

        $spreadsheet = $this->loadSpreadsheet($response->getCallback());
        $this->assertNotNull($spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE));
        $this->assertCount(2, $spreadsheet->getSheet(0)->getDrawingCollection());

        $rows = $spreadsheet->getSheet(0)->toArray(null, true, false);
        $this->assertSame('Descriptifs des parcours', $rows[0][2]);
        $this->assertStringContainsString('Campagne 2027-2028', (string)$rows[1][0]);

        $this->assertSame([
            'ID Parcours',
            'Composante',
            'Type de diplôme',
            'Formation',
            'Parcours',
            'Ville',
            'Texte automatique',
            'Texte manuel',
        ], $rows[3]);

        // Sorted alphabetically by composante: IUT before UFR Sciences
        $this->assertSame([
            202.0,
            'IUT',
            'BUT',
            'BUT - MMI',
            'Création numérique',
            'Troyes',
            null,
            null,
        ], $rows[4]);

        $this->assertSame([
            101.0,
            'UFR Sciences',
            'Master',
            'Master - Informatique',
            'IA & Data',
            'Reims',
            'Parcours non ouvert',
            'Accueil spécifique',
        ], $rows[5]);
    }

    private function createExporter(): PilotageParcoursExcelExporter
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

        return new PilotageParcoursExcelExporter($renderer);
    }

    private function createParcours(
        string  $composante,
        string  $typeDiplome,
        string  $mention,
        string  $parcoursLibelle,
        ?string $villeLibelle = null,
        ?string $formationVilleLibelle = null,
        ?string $auto = null,
        ?string $manuel = null,
        ?string $lienCourt = null,
        ?int $id = null,
    ): Parcours
    {
        $comp = (new Composante())->setLibelle($composante);
        $td = (new TypeDiplome())->setLibelle($typeDiplome)->setLibelleCourt($typeDiplome);
        $m = (new Mention())->setLibelle($mention);

        $formation = (new Formation())
            ->setComposantePorteuse($comp)
            ->setTypeDiplome($td)
            ->setMention($m);

        if ($formationVilleLibelle !== null) {
            $formation->addLocalisationMention((new Ville())->setLibelle($formationVilleLibelle));
        }

        $parcours = (new Parcours())
            ->setFormation($formation)
            ->setLibelle($parcoursLibelle)
            ->setDescriptifHautPageAutomatique($auto)
            ->setDescriptifHautPage($manuel)
            ->setLienCourt($lienCourt);

        if ($id !== null) {
            $reflection = new \ReflectionProperty(Parcours::class, 'id');
            $reflection->setValue($parcours, $id);
        }

        if ($villeLibelle !== null) {
            $parcours->setLocalisation((new Ville())->setLibelle($villeLibelle));
        }

        return $parcours;
    }

    private function loadSpreadsheet(?callable $callback): Spreadsheet
    {
        $this->assertNotNull($callback);

        ob_start();
        $callback();
        $content = (string)ob_get_clean();

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $content);

        try {
            return IOFactory::load($tmpFile);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testExportLiensCourtsGeneratesExpectedSpreadsheet(): void
    {
        $exporter = $this->createExporter();
        $campagne = (new CampagneCollecte())->setLibelle('2027-2028');

        $parcours = $this->createParcours(
            composante: 'UFR Lettres',
            typeDiplome: 'Licence',
            mention: 'Histoire',
            parcoursLibelle: 'Archéologie',
            villeLibelle: 'Reims',
            lienCourt: 'licence-histoire-archeologie',
            id: 303,
        );

        $response = $exporter->exportLiensCourts([$parcours], $campagne);
        $this->assertInstanceOf(StreamedResponse::class, $response);

        $this->assertStringContainsString('export-liens-courts-parcours', (string)$response->headers->get('Content-Disposition'));

        $spreadsheet = $this->loadSpreadsheet($response->getCallback());
        $this->assertNotNull($spreadsheet->getSheetByName(ExportBranding::ABOUT_SHEET_TITLE));

        $rows = $spreadsheet->getSheet(0)->toArray(null, true, false);
        $this->assertSame('Liens courts des parcours', $rows[0][2]);
        $this->assertSame([
            'ID Parcours',
            'Composante',
            'Type de diplôme',
            'Formation',
            'Parcours',
            'Ville',
            'Lien court',
        ], $rows[3]);

        $this->assertSame([
            303.0,
            'UFR Lettres',
            'Licence',
            'Licence - Histoire',
            'Archéologie',
            'Reims',
            'licence-histoire-archeologie',
        ], $rows[4]);
    }
}
