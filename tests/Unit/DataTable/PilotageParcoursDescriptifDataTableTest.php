<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\PilotageParcoursDescriptifDataTable;
use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Repository\CampagneCollecteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Model\Filters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PilotageParcoursDescriptifDataTableTest extends TestCase
{
    public static function provideTypeDescriptifFilterCases(): iterable
    {
        yield 'all' => ['all', [], ['descriptifHautPage']];

        yield 'with_text' => [
            'with_text',
            [
                "e.descriptifHautPage IS NOT NULL AND TRIM(e.descriptifHautPage) != ''",
                'OR',
                "e.descriptifHautPageAutomatique IS NOT NULL AND TRIM(e.descriptifHautPageAutomatique) != ''",
            ],
        ];

        yield 'without_text' => [
            'without_text',
            [
                "e.descriptifHautPage IS NULL OR TRIM(e.descriptifHautPage) = ''",
                'AND',
                "e.descriptifHautPageAutomatique IS NULL OR TRIM(e.descriptifHautPageAutomatique) = ''",
            ],
        ];

        yield 'with_manuel' => [
            'with_manuel',
            ["e.descriptifHautPage IS NOT NULL AND TRIM(e.descriptifHautPage) != ''"],
            ['descriptifHautPageAutomatique'],
        ];

        yield 'with_auto' => [
            'with_auto',
            ["e.descriptifHautPageAutomatique IS NOT NULL AND TRIM(e.descriptifHautPageAutomatique) != ''"],
            ['e.descriptifHautPage '],
        ];

        yield 'manuel_only' => [
            'manuel_only',
            [
                "e.descriptifHautPage IS NOT NULL AND TRIM(e.descriptifHautPage) != ''",
                "e.descriptifHautPageAutomatique IS NULL OR TRIM(e.descriptifHautPageAutomatique) = ''",
            ],
        ];

        yield 'auto_only' => [
            'auto_only',
            [
                "e.descriptifHautPageAutomatique IS NOT NULL AND TRIM(e.descriptifHautPageAutomatique) != ''",
                "e.descriptifHautPage IS NULL OR TRIM(e.descriptifHautPage) = ''",
            ],
        ];

        yield 'both' => [
            'both',
            [
                "e.descriptifHautPage IS NOT NULL AND TRIM(e.descriptifHautPage) != ''",
                "e.descriptifHautPageAutomatique IS NOT NULL AND TRIM(e.descriptifHautPageAutomatique) != ''",
            ],
        ];
    }

    public function testTypeDescriptifFilterExposesAllExpectedOptions(): void
    {
        $table = $this->createTable();
        $filters = $table->configureFilters(new Filters());

        $typeDescriptifFilter = $filters->get('typeDescriptif');
        $this->assertNotNull($typeDescriptifFilter);

        $serialized = $typeDescriptifFilter->jsonSerialize();
        $this->assertSame([
            'all' => 'Tous les parcours',
            'with_text' => 'Avec texte (au moins un)',
            'without_text' => 'Sans texte',
            'with_manuel' => 'Avec descriptif manuel',
            'with_auto' => 'Avec descriptif automatique',
            'manuel_only' => 'Descriptif manuel uniquement',
            'auto_only' => 'Descriptif automatique uniquement',
            'both' => 'Les deux descriptifs renseignés',
        ], $serialized['options']);
    }

    private function createTable(): PilotageParcoursDescriptifDataTable
    {
        return new PilotageParcoursDescriptifDataTable(
            $this->createMock(DataUserSession::class),
            $this->createMock(CampagneCollecteRepository::class),
        );
    }

    public function testCustomizeQueryBuilderDoesNotExcludeParcoursWithoutText(): void
    {
        $campagne = new CampagneCollecte();
        $dataUserSession = $this->createMock(DataUserSession::class);
        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $campagneRepo = $this->createMock(CampagneCollecteRepository::class);
        $table = new PilotageParcoursDescriptifDataTable($dataUserSession, $campagneRepo);

        $qb = $this->createQueryBuilder();
        $request = new DataTableRequest(draw: 1, columns: new Columns([]));

        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        $this->assertStringContainsString('filter_dp.campagneCollecte = :filterCampagne', $dql);
        $this->assertStringContainsString('filter_dp.id IS NOT NULL OR filter_form.dpe = :filterCampagne', $dql);
        $this->assertStringNotContainsString('etatsFermes', $dql);
        $this->assertStringNotContainsString('descriptifHautPage', $dql);
        $this->assertStringNotContainsString('descriptifHautPageAutomatique', $dql);
    }

    public function testEtatOuvertureFilterAppliesExpectedDql(): void
    {
        $table = $this->createTable();
        $filters = $table->configureFilters(new Filters());
        $filter = $filters->get('etatOuverture');
        $this->assertNotNull($filter);

        $serialized = $filter->jsonSerialize();
        $this->assertSame([
            'all' => 'Tous les parcours',
            'open' => 'Ouverts',
            'closed' => 'Non ouverts / Fermés',
        ], $serialized['options']);

        $qbAll = $this->createQueryBuilder();
        $filter->apply($qbAll, 'all', 'e');
        $this->assertSame('', (string)$qbAll->getDQLPart('where'));

        $qbOpen = $this->createQueryBuilder();
        $filter->apply($qbOpen, 'open', 'e');
        $whereOpen = (string)$qbOpen->getDQLPart('where');
        $this->assertStringContainsString('filter_dp.etatReconduction NOT IN (:etatsFermes)', $whereOpen);
        $this->assertStringContainsString('filter_form.etatReconduction NOT IN (:etatsFermes)', $whereOpen);

        $qbClosed = $this->createQueryBuilder();
        $filter->apply($qbClosed, 'closed', 'e');
        $whereClosed = (string)$qbClosed->getDQLPart('where');
        $this->assertStringContainsString('filter_dp.etatReconduction IN (:etatsFermes)', $whereClosed);
        $this->assertStringContainsString('filter_form.etatReconduction IN (:etatsFermes)', $whereClosed);
    }

    private function createQueryBuilder(): QueryBuilder
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $qb->select('e')->from(Parcours::class, 'e');

        return $qb;
    }

    #[DataProvider('provideTypeDescriptifFilterCases')]
    public function testTypeDescriptifFilterAppliesExpectedDql(string $filterValue, array $expectedSnippets, array $unexpectedSnippets = []): void
    {
        $table = $this->createTable();
        $filters = $table->configureFilters(new Filters());
        $filter = $filters->get('typeDescriptif');
        $this->assertNotNull($filter);

        $qb = $this->createQueryBuilder();
        $filter->apply($qb, $filterValue, 'e');

        $where = (string)$qb->getDQLPart('where');
        foreach ($expectedSnippets as $snippet) {
            $this->assertStringContainsString($snippet, $where);
        }
        foreach ($unexpectedSnippets as $snippet) {
            $this->assertStringNotContainsString($snippet, $where);
        }
    }
}
