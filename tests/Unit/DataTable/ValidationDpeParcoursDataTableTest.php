<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\ValidationDpeParcoursDataTable;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Enums\EtatPublicationEnum;
use App\Enums\TypeModificationDpeEnum;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Model\Filters;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ValidationDpeParcoursDataTableTest extends TestCase
{
    public function testConfigureFiltersIncludesAllColumnFiltersForAdmin(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);

        $table = new ValidationDpeParcoursDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $filters = $table->configureFilters(new Filters());

        foreach ([
                     'composante',
                     'formationParcours',
                     'classique',
                     'typeDiplome',
                     'etatPublication',
                     'etatReconduction',
                     'bcc',
                     'mccc',
                     'remplissage',
                     'coherenceStatus',
                 ] as $name) {
            $this->assertNotNull($filters->get($name), sprintf('Filter "%s" should be registered', $name));
        }
    }

    public function testConfigureFiltersExcludesCoherenceForNonAdmin(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(false);

        $table = new ValidationDpeParcoursDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $filters = $table->configureFilters(new Filters());

        $this->assertNull($filters->get('coherenceStatus'));
        $this->assertNotNull($filters->get('bcc'));
        $this->assertNotNull($filters->get('mccc'));
        $this->assertNotNull($filters->get('remplissage'));
    }

    public function testConfigureColumnsSetsRoleAdminPermissionOnCoherence(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);

        $table = new ValidationDpeParcoursDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $columns = [];
        foreach ($table->configureColumns() as $column) {
            $columns[$column->getName()] = $column;
        }

        $this->assertArrayHasKey('select', $columns);
        $this->assertArrayHasKey('composante', $columns);
        $this->assertArrayHasKey('formationParcours', $columns);
        $this->assertArrayHasKey('etatValidation', $columns);
        $this->assertArrayHasKey('bcc', $columns);
        $this->assertArrayHasKey('mccc', $columns);
        $this->assertArrayHasKey('remplissage', $columns);
        $this->assertArrayHasKey('coherence', $columns);
        $this->assertArrayHasKey('actions', $columns);
        $this->assertSame('ROLE_ADMIN', $columns['coherence']->getPermission());
    }

    public function testCustomizeQueryBuilderJoinsAndScopesCampaign(): void
    {
        $campagne = new CampagneCollecte();
        $dataUserSession = $this->createStub(DataUserSession::class);
        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $table = new ValidationDpeParcoursDataTable($dataUserSession, $auth);

        $em = $this->createStub(EntityManagerInterface::class);
        $qb = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');

        $request = new DataTableRequest(draw: 1, columns: new Columns([]));
        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        $this->assertStringContainsString('e.campagneCollecte = :campagne', $dql);
        $this->assertStringContainsString('val_parcours.coherenceAnalyse', $dql);
        $this->assertStringContainsString('val_remplissage_pct', $dql);
    }

    public function testColumnFiltersApplyExpectedDql(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);

        $table = new ValidationDpeParcoursDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $filters = $table->configureFilters(new Filters());
        $em = $this->createStub(EntityManagerInterface::class);

        $qbBcc = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');
        $filters->get('bcc')?->apply($qbBcc, '1', 'e');
        $this->assertStringContainsString('val_parcours.etatSteps', (string)$qbBcc->getDQLPart('where'));

        $qbMccc = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');
        $filters->get('mccc')?->apply($qbMccc, '0', 'e');
        $this->assertStringContainsString('val_parcours.etatSteps', (string)$qbMccc->getDQLPart('where'));

        $qbRemplissage = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');
        $filters->get('remplissage')?->apply($qbRemplissage, '100', 'e');
        $this->assertStringContainsString('val_parcours.remplissage', (string)$qbRemplissage->getDQLPart('where'));

        $qbPub = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');
        $filters->get('etatPublication')?->apply($qbPub, EtatPublicationEnum::publie_offre->value, 'e');
        $this->assertStringContainsString('e.etatPublication', (string)$qbPub->getDQLPart('where'));

        $qbRecond = (new QueryBuilder($em))->select('e')->from(DpeParcours::class, 'e');
        $filters->get('etatReconduction')?->apply($qbRecond, TypeModificationDpeEnum::CREATION->value, 'e');
        $this->assertStringContainsString('e.etatReconduction', (string)$qbRecond->getDQLPart('where'));
    }
}
