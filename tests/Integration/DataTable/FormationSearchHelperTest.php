<?php

declare(strict_types=1);

namespace App\Tests\Integration\DataTable;

use App\DataTable\ConseilDocumentsChangeRfDataTable;
use App\DataTable\ConseilDocumentsDpeFormationDataTable;
use App\DataTable\ConseilDocumentsDpeParcoursDataTable;
use App\DataTable\Helper\FormationSearchHelper;
use App\DataTable\PilotageCoherenceDataTable;
use App\DataTable\PilotageParcoursDescriptifDataTable;
use App\DataTable\PilotageParcoursLiensCourtsDataTable;
use App\Entity\Parcours;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FormationSearchHelperTest extends KernelTestCase
{
    public function testBuildSearchPredicateGeneratesExecutableDqlOnParcours(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $qb = $em->createQueryBuilder()
            ->select('p')
            ->from(Parcours::class, 'p');

        $predicate = FormationSearchHelper::buildSearchPredicate($qb, 'p', 'formation', 'info', 'search_term');
        self::assertNotNull($predicate);
        self::assertStringNotContainsString('.libelle LIKE', $predicate);

        $qb->andWhere($predicate)->setMaxResults(5);
        $results = $qb->getQuery()->getResult();
        self::assertIsArray($results);
    }

    public function testFixedDataTablesDoNotReferenceFormationLibelleColumn(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $tables = [
            PilotageCoherenceDataTable::class,
            PilotageParcoursLiensCourtsDataTable::class,
            PilotageParcoursDescriptifDataTable::class,
            ConseilDocumentsChangeRfDataTable::class,
            ConseilDocumentsDpeFormationDataTable::class,
            ConseilDocumentsDpeParcoursDataTable::class,
        ];

        foreach ($tables as $tableClass) {
            $table = $container->get($tableClass);
            foreach ($table->configureColumns() as $column) {
                self::assertNotSame('formation.libelle', $column->getSearchField(), $tableClass);
                self::assertNotSame('parcours.formation.libelle', $column->getSearchField(), $tableClass);
            }
        }
    }
}
