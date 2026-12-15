<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\ValidationFicheMatiereDataTable;
use App\Entity\CampagneCollecte;
use App\Entity\FicheMatiere;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Filters;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ValidationFicheMatiereDataTableTest extends TestCase
{
    public function testConfigureDataTableUsesPageLength20AndForwardsParams(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $table = new ValidationFicheMatiereDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $configured = $table->configureDataTable(new DataTable('validation-fiche'));
        $options = $configured->getOptions();

        $this->assertSame(20, $options['pageLength'] ?? null);
    }

    public function testConfigureFiltersIncludesAllAdaptedFiltersForAdmin(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);

        $table = new ValidationFicheMatiereDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $filters = $table->configureFilters(new Filters());

        foreach ([
                     'libelle',
                     'composante',
                     'formationParcours',
                     'typeDiplome',
                     'responsableFicheMatiere',
                     'utilise',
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

        $table = new ValidationFicheMatiereDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $filters = $table->configureFilters(new Filters());

        $this->assertNull($filters->get('coherenceStatus'));
        $this->assertNotNull($filters->get('libelle'));
        $this->assertNotNull($filters->get('remplissage'));
    }

    public function testConfigureColumnsSetsRoleAdminPermissionOnCoherence(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);

        $table = new ValidationFicheMatiereDataTable(
            $this->createStub(DataUserSession::class),
            $auth,
        );

        $columns = [];
        foreach ($table->configureColumns() as $column) {
            $columns[$column->getName()] = $column;
        }

        $this->assertArrayHasKey('select', $columns);
        $this->assertArrayHasKey('libelle', $columns);
        $this->assertArrayHasKey('composante', $columns);
        $this->assertArrayHasKey('formationParcours', $columns);
        $this->assertArrayHasKey('etatFiche', $columns);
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
        $table = new class ($dataUserSession, $auth) {
            public function __construct(
                private readonly DataUserSession               $dataUserSession,
                private readonly AuthorizationCheckerInterface $auth,
            )
            {
            }

            public function run(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
            {
                $inner = new ValidationFicheMatiereDataTable($this->dataUserSession, $this->auth);
                $method = new \ReflectionMethod($inner, 'customizeQueryBuilder');

                return $method->invoke($inner, $qb, $request);
            }
        };

        $em = $this->createStub(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $qb->select('f')->from(FicheMatiere::class, 'f');

        $request = new DataTableRequest(
            draw: 1,
            columns: new Columns([]),
            start: 0,
            length: 20,
        );

        $resultQb = $table->run($qb, $request);
        $dql = $resultQb->getDQL();

        $this->assertStringContainsString('f.campagneCollecte = :campagne', $dql);
        $this->assertStringContainsString('f.parcours', $dql);
        $this->assertStringContainsString('val_fm_formation.composantePorteuse', $dql);
        $this->assertStringContainsString('f.coherenceAnalyse', $dql);
    }
}
