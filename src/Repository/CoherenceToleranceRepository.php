<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CoherenceAnalyse;
use App\Entity\CoherenceTolerance;
use App\Entity\FicheMatiere;
use App\Entity\Parcours;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CoherenceTolerance>
 */
class CoherenceToleranceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CoherenceTolerance::class);
    }

    /**
     * @return list<CoherenceTolerance>
     */
    public function findForParcours(Parcours $parcours): array
    {
        $id = $parcours->getId();
        if ($id === null) {
            return [];
        }

        return $this->findBy(
            [
                'entityType' => CoherenceAnalyse::TYPE_PARCOURS,
                'entityId' => $id,
            ],
            ['createdAt' => 'DESC']
        );
    }

    /**
     * @return list<CoherenceTolerance>
     */
    public function findForFicheMatiere(FicheMatiere $ficheMatiere): array
    {
        $id = $ficheMatiere->getId();
        if ($id === null) {
            return [];
        }

        return $this->findBy(
            [
                'entityType' => CoherenceAnalyse::TYPE_FICHE_MATIERE,
                'entityId' => $id,
            ],
            ['createdAt' => 'DESC']
        );
    }

    public function findExisting(
        string  $entityType,
        int     $entityId,
        string  $scope,
        ?string $field,
        ?string $category,
    ): ?CoherenceTolerance
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.entityType = :entityType')
            ->andWhere('t.entityId = :entityId')
            ->andWhere('t.scope = :scope')
            ->setParameter('entityType', $entityType)
            ->setParameter('entityId', $entityId)
            ->setParameter('scope', $scope)
            ->orderBy('t.createdAt', 'DESC')
            ->setMaxResults(1);

        if ($field === null) {
            $qb->andWhere('t.field IS NULL');
        } else {
            $qb->andWhere('t.field = :field')->setParameter('field', $field);
        }

        if ($category === null) {
            $qb->andWhere('t.category IS NULL');
        } else {
            $qb->andWhere('t.category = :category')->setParameter('category', $category);
        }

        /** @var ?CoherenceTolerance $result */
        $result = $qb->getQuery()->getOneOrNullResult();

        return $result;
    }
}
