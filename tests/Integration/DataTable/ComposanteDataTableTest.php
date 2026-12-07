<?php

declare(strict_types=1);

namespace App\Tests\Integration\DataTable;

use App\DataTable\ComposanteDataTable;
use App\Entity\Composante;
use App\Entity\User;
use App\Tests\Support\DatabaseTrait;
use App\Tests\Support\TestCase;
use Pentiminax\UX\DataTables\Column\AbstractColumn;

final class ComposanteDataTableTest extends TestCase
{
    use DatabaseTrait;

    public function testUserColumnsDoNotReferenceNonExistentDisplayField(): void
    {
        /** @var ComposanteDataTable $table */
        $table = $this->getService(ComposanteDataTable::class);

        foreach ($table->configureColumns() as $column) {
            self::assertNotSame('directeur.display', $column->getSearchField());
            self::assertNotSame('responsableDpe.display', $column->getSearchField());
        }
    }

    public function testGlobalSearchOnDirecteurAndResponsableDpeExecutesValidDqlAndMatchesNames(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $directeur = (new User())
            ->setUsername('dir_' . $suffix)
            ->setEmail('claire.martin.' . $suffix . '@univ-reims.fr');
        $directeur->setNom('Martin' . $suffix);
        $directeur->setPrenom('Claire');

        $responsable = (new User())
            ->setUsername('resp_' . $suffix)
            ->setEmail('lucie.durand.' . $suffix . '@univ-reims.fr');
        $responsable->setNom('Durand' . $suffix);
        $responsable->setPrenom('Lucie');

        $composante = (new Composante())
            ->setLibelle('Composante Test ' . $suffix)
            ->setDirecteur($directeur)
            ->setResponsableDpe($responsable);

        $this->persistAll([$directeur, $responsable, $composante]);

        /** @var ComposanteDataTable $table */
        $table = $this->getService(ComposanteDataTable::class);
        $columns = iterator_to_array($table->configureColumns());

        $directeurCol = null;
        $respCol = null;
        foreach ($columns as $column) {
            if ($column instanceof AbstractColumn && $column->getField() === 'directeur') {
                $directeurCol = $column;
            }
            if ($column instanceof AbstractColumn && $column->getField() === 'responsableDpe') {
                $respCol = $column;
            }
        }

        self::assertNotNull($directeurCol);
        self::assertNotNull($respCol);

        $qb = $this->entityManager->createQueryBuilder()
            ->select('COUNT(e)')
            ->from(Composante::class, 'e');

        $dirPredicate = $directeurCol->buildSearchPredicate($qb, 'e', 'Claire Martin' . $suffix, 'search_param_0');
        $respPredicate = $respCol->buildSearchPredicate($qb, 'e', 'Durand' . $suffix, 'search_param_1');

        self::assertNotNull($dirPredicate);
        self::assertNotNull($respPredicate);

        $qb->where($qb->expr()->orX($dirPredicate, $respPredicate));
        $count = (int)$qb->getQuery()->getSingleScalarResult();

        self::assertSame(1, $count);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownDatabase();
        parent::tearDown();
    }
}
