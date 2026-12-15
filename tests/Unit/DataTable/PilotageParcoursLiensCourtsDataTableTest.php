<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\PilotageParcoursLiensCourtsDataTable;
use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Enums\TypeModificationDpeEnum;
use App\Repository\CampagneCollecteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Model\Filters;
use PHPUnit\Framework\TestCase;

final class PilotageParcoursLiensCourtsDataTableTest extends TestCase
{
    public function testCustomizeQueryBuilderScopesCampaignWithoutExcludingClosedParcours(): void
    {
        $campagne = new CampagneCollecte();
        $dataUserSession = $this->createMock(DataUserSession::class);
        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $campagneRepo = $this->createMock(CampagneCollecteRepository::class);
        $table = new PilotageParcoursLiensCourtsDataTable($dataUserSession, $campagneRepo);

        $em = $this->createMock(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $qb->select('e')->from(Parcours::class, 'e');

        $request = new DataTableRequest(draw: 1, columns: new Columns([]));

        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        $this->assertStringContainsString('filter_dp.campagneCollecte = :filterCampagne', $dql);
        $this->assertStringContainsString('filter_dp.id IS NOT NULL OR filter_form.dpe = :filterCampagne', $dql);
        $this->assertStringNotContainsString('etatsFermes', $dql);
    }

    public function testEtatOuvertureFilterAppliesExpectedDql(): void
    {
        $table = new PilotageParcoursLiensCourtsDataTable(
            $this->createMock(DataUserSession::class),
            $this->createMock(CampagneCollecteRepository::class),
        );

        $filters = $table->configureFilters(new Filters());
        $filter = $filters->get('etatOuverture');
        $this->assertNotNull($filter);

        $em = $this->createMock(EntityManagerInterface::class);

        $qbOpen = (new QueryBuilder($em))->select('e')->from(Parcours::class, 'e');
        $filter->apply($qbOpen, 'open', 'e');
        $whereOpen = (string)$qbOpen->getDQLPart('where');
        $this->assertStringContainsString('filter_dp.etatReconduction NOT IN (:etatsFermes)', $whereOpen);
        $this->assertStringContainsString('filter_form.etatReconduction NOT IN (:etatsFermes)', $whereOpen);
        $this->assertSame(TypeModificationDpeEnum::etatsFermes(), $qbOpen->getParameter('etatsFermes')?->getValue());

        $qbClosed = (new QueryBuilder($em))->select('e')->from(Parcours::class, 'e');
        $filter->apply($qbClosed, 'closed', 'e');
        $whereClosed = (string)$qbClosed->getDQLPart('where');
        $this->assertStringContainsString('filter_dp.etatReconduction IN (:etatsFermes)', $whereClosed);
        $this->assertStringContainsString('filter_form.etatReconduction IN (:etatsFermes)', $whereClosed);
    }
}
