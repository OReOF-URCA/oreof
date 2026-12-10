<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classes\Export;

use App\Classes\Export\ExportMccc;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Repository\DpeParcoursRepository;
use App\Repository\FormationRepository;
use App\TypeDiplome\TypeDiplomeHandlerInterface;
use App\TypeDiplome\TypeDiplomeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class ExportMcccTest extends TestCase
{
    private string $tempDir;

    public function testExportZipResolvesDpeParcoursAndWritesArchiveWithFullFlag(): void
    {
        $campagne = $this->createCampagne(7, '2027-2028');
        $dpeParcours = $this->createDpeParcours('Licence', 'Informatique', 'L');

        $formationRepository = $this->createMock(FormationRepository::class);
        $formationRepository->expects(self::never())->method('findOneBy');

        $dpeParcoursRepository = $this->createMock(DpeParcoursRepository::class);
        $dpeParcoursRepository->expects(self::once())
            ->method('findOneBy')
            ->with(['id' => 42, 'campagneCollecte' => 7])
            ->willReturn($dpeParcours);

        $handler = $this->createMock(TypeDiplomeHandlerInterface::class);
        $handler->expects(self::once())
            ->method('exportAndSaveExcelMccc')
            ->with(
                self::callback(static fn(string $dir): bool => str_ends_with($dir, '/mccc/')),
                $campagne,
                $dpeParcours->getParcours(),
                null,
                null,
                true
            )
            ->willReturnCallback(static function (string $dir): string {
                file_put_contents($dir . 'mccc_info.xlsx', 'dummy-xlsx');

                return 'mccc_info.xlsx';
            });

        $exportMccc = new ExportMccc($formationRepository, $dpeParcoursRepository);
        $exportMccc->export(
            $this->tempDir . '/',
            $this->createResolver('L', $handler),
            [42],
            $campagne,
            null,
            'xlsx',
            false
        );

        $zipFileName = $exportMccc->exportZip();
        $zipPath = $this->tempDir . '/zip/' . $zipFileName;

        self::assertFileExists($zipPath);
        self::assertFileDoesNotExist($this->tempDir . '/mccc/mccc_info.xlsx');

        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);
        self::assertSame(1, $zip->numFiles);
        self::assertNotFalse($zip->locateName('Informatique/mccc_info.xlsx'));
        $zip->close();
    }

    private function createCampagne(int $id, string $libelle): CampagneCollecte
    {
        $campagne = $this->createStub(CampagneCollecte::class);
        $campagne->method('getId')->willReturn($id);
        $campagne->method('getLibelle')->willReturn($libelle);

        return $campagne;
    }

    private function createDpeParcours(string $typeLibelle, string $mentionLibelle, string $typeCourt): DpeParcours
    {
        $typeDiplome = (new TypeDiplome())
            ->setLibelle($typeLibelle)
            ->setLibelleCourt($typeCourt);

        $mention = (new Mention())->setLibelle($mentionLibelle);

        $formation = (new Formation())
            ->setTypeDiplome($typeDiplome)
            ->setMention($mention);

        $parcours = (new Parcours())
            ->setLibelle('Parcours unique')
            ->setFormation($formation);

        return (new DpeParcours())
            ->setParcours($parcours)
            ->setFormation($formation);
    }

    private function createResolver(string $code, TypeDiplomeHandlerInterface $handler): TypeDiplomeResolver
    {
        $container = new class ($code, $handler) implements ContainerInterface {
            public function __construct(
                private readonly string                      $code,
                private readonly TypeDiplomeHandlerInterface $handler,
            )
            {
            }

            public function get(string $id): mixed
            {
                return $this->handler;
            }

            public function has(string $id): bool
            {
                return $id === $this->code;
            }
        };

        return new TypeDiplomeResolver($container);
    }

    public function testExportZipPdfLightPassesVersionFullFalse(): void
    {
        $campagne = $this->createCampagne(7, '2027-2028');
        $dpeParcours = $this->createDpeParcours('Licence', 'Mathématiques', 'L');

        $formationRepository = $this->createStub(FormationRepository::class);
        $dpeParcoursRepository = $this->createMock(DpeParcoursRepository::class);
        $dpeParcoursRepository->expects(self::once())
            ->method('findOneBy')
            ->with(['id' => 99, 'campagneCollecte' => 7])
            ->willReturn($dpeParcours);

        $handler = $this->createMock(TypeDiplomeHandlerInterface::class);
        $handler->expects(self::once())
            ->method('exportAndSavePdfMccc')
            ->with(
                self::callback(static fn(string $dir): bool => str_ends_with($dir, '/pdf/')),
                $campagne,
                $dpeParcours->getParcours(),
                null,
                null,
                false
            )
            ->willReturnCallback(static function (string $dir): string {
                file_put_contents($dir . 'mccc_maths.pdf', 'dummy-pdf');

                return 'mccc_maths.pdf';
            });

        $exportMccc = new ExportMccc($formationRepository, $dpeParcoursRepository);
        $exportMccc->export(
            $this->tempDir . '/',
            $this->createResolver('L', $handler),
            [99],
            $campagne,
            null,
            'pdf',
            true
        );

        $zipFileName = $exportMccc->exportZip();
        $zipPath = $this->tempDir . '/zip/' . $zipFileName;

        self::assertFileExists($zipPath);
        self::assertFileDoesNotExist($this->tempDir . '/pdf/mccc_maths.pdf');

        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);
        self::assertNotFalse($zip->locateName('Mathématiques/mccc_maths.pdf'));
        $zip->close();
    }

    public function testExportZipCreatesValidArchiveEvenWhenNoFilesAreGenerated(): void
    {
        $campagne = $this->createCampagne(7, '2027-2028');
        $dpeParcours = $this->createDpeParcours('Diplôme d’établissement', 'Formation test', 'NC');

        $formationRepository = $this->createStub(FormationRepository::class);
        $dpeParcoursRepository = $this->createMock(DpeParcoursRepository::class);
        $dpeParcoursRepository->expects(self::exactly(2))
            ->method('findOneBy')
            ->willReturnOnConsecutiveCalls($dpeParcours, null);

        $handler = $this->createMock(TypeDiplomeHandlerInterface::class);
        $handler->expects(self::once())
            ->method('exportAndSaveExcelMccc')
            ->willReturn('');

        $exportMccc = new ExportMccc($formationRepository, $dpeParcoursRepository);
        $exportMccc->export(
            $this->tempDir . '/',
            $this->createResolver('NC', $handler),
            [12, 999],
            $campagne,
            null,
            'xlsx',
            false
        );

        $zipFileName = $exportMccc->exportZip();
        $zipPath = $this->tempDir . '/zip/' . $zipFileName;

        self::assertFileExists($zipPath);

        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);
        self::assertSame(1, $zip->numFiles);
        self::assertNotFalse($zip->locateName('README.txt'));
        $zip->close();
    }

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/oreof_export_mccc_test_' . uniqid('', true);
        mkdir($this->tempDir, 0775, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempDir);
    }
}
