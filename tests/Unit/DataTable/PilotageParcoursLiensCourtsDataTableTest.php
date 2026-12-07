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
use PHPUnit\Framework\TestCase;

final class PilotageParcoursLiensCourtsDataTableTest extends TestCase
{
    public function testCustomizeQueryBuilderScopesCampaignAndExcludesClosedParcours(): void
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
        $this->assertStringContainsString('filter_dp.etatReconduction NOT IN (:etatsFermes)', $dql);
        $this->assertStringContainsString('filter_form.etatReconduction NOT IN (:etatsFermes)', $dql);
        $this->assertSame(TypeModificationDpeEnum::etatsFermes(), $qb->getParameter('etatsFermes')?->getValue());
        $this->assertContains(TypeModificationDpeEnum::NON_OUVERTURE, TypeModificationDpeEnum::etatsFermes());
        $this->assertContains(TypeModificationDpeEnum::NON_OUVERTURE_SES, TypeModificationDpeEnum::etatsFermes());
        $this->assertContains(TypeModificationDpeEnum::NON_OUVERTURE_CFVU, TypeModificationDpeEnum::etatsFermes());
        $this->assertContains(TypeModificationDpeEnum::FERMETURE_DEFINITIVE, TypeModificationDpeEnum::etatsFermes());
        $this->assertNotContains(TypeModificationDpeEnum::OUVERT, TypeModificationDpeEnum::etatsFermes());
        $this->assertNotContains(TypeModificationDpeEnum::MODIFICATION_TEXTE, TypeModificationDpeEnum::etatsFermes());
        $this->assertNotContains(TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE, TypeModificationDpeEnum::etatsFermes());
    }
}
