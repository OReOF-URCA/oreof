<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ExportV2Modele;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExportV2Modele>
 */
class ExportV2ModeleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExportV2Modele::class);
    }

    /**
     * @return list<ExportV2Modele>
     */
    public function findVisibleForUser(?User $user, bool $isAdmin = false): array
    {
        $qb = $this->createQueryBuilder('m')
            ->orderBy('m.partage', 'DESC')
            ->addOrderBy('m.libelle', 'ASC');

        if (!$isAdmin) {
            if ($user instanceof User && $user->getId() !== null) {
                $qb->where('m.partage = true OR m.auteur = :user')
                    ->setParameter('user', $user);
            } else {
                $qb->where('m.partage = true');
            }
        }

        /** @var list<ExportV2Modele> $results */
        $results = $qb->getQuery()->getResult();

        return $results;
    }
}
