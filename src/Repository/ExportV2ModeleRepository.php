<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Composante;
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
    public function findVisibleForUser(?User $user, bool $isGlobalManager = false): array
    {
        return $this->findVisibleForContext($user, $isGlobalManager, null);
    }

    /**
     * @return list<ExportV2Modele>
     */
    public function findVisibleForContext(
        ?User       $user,
        bool        $isGlobalManager = false,
        ?Composante $lockedComposante = null,
    ): array
    {
        $qb = $this->createQueryBuilder('m')
            ->leftJoin('m.composante', 'c')
            ->addSelect('c')
            ->orderBy('m.visibilite', 'ASC')
            ->addOrderBy('c.libelle', 'ASC')
            ->addOrderBy('m.libelle', 'ASC');

        $hasUser = $user instanceof User && $user->getId() !== null;

        if ($lockedComposante instanceof Composante) {
            $globalVisibilities = $isGlobalManager
                ? [ExportV2Modele::VISIBILITE_ETABLISSEMENT, ExportV2Modele::VISIBILITE_ADMIN_SES]
                : [ExportV2Modele::VISIBILITE_ETABLISSEMENT];

            if ($hasUser) {
                $qb->where(
                    '(m.visibilite IN (:globalVis) OR (m.visibilite = :compVis AND m.composante = :composante) OR (m.visibilite = :persoVis AND m.auteur = :user AND (m.composante = :composante OR m.composante IS NULL)))'
                )
                    ->setParameter('globalVis', $globalVisibilities)
                    ->setParameter('compVis', ExportV2Modele::VISIBILITE_COMPOSANTE)
                    ->setParameter('persoVis', ExportV2Modele::VISIBILITE_PERSONNEL)
                    ->setParameter('composante', $lockedComposante)
                    ->setParameter('user', $user);
            } else {
                $qb->where('(m.visibilite IN (:globalVis) OR (m.visibilite = :compVis AND m.composante = :composante))')
                    ->setParameter('globalVis', $globalVisibilities)
                    ->setParameter('compVis', ExportV2Modele::VISIBILITE_COMPOSANTE)
                    ->setParameter('composante', $lockedComposante);
            }
        } elseif ($isGlobalManager) {
            $globalVisibilities = [
                ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                ExportV2Modele::VISIBILITE_ADMIN_SES,
                ExportV2Modele::VISIBILITE_COMPOSANTE,
            ];

            if ($hasUser) {
                $qb->where('(m.visibilite IN (:globalVis) OR (m.visibilite = :persoVis AND m.auteur = :user))')
                    ->setParameter('globalVis', $globalVisibilities)
                    ->setParameter('persoVis', ExportV2Modele::VISIBILITE_PERSONNEL)
                    ->setParameter('user', $user);
            } else {
                $qb->where('m.visibilite IN (:globalVis)')
                    ->setParameter('globalVis', $globalVisibilities);
            }
        } elseif ($hasUser) {
            $qb->where('(m.visibilite = :etabVis OR (m.visibilite = :persoVis AND m.auteur = :user))')
                ->setParameter('etabVis', ExportV2Modele::VISIBILITE_ETABLISSEMENT)
                ->setParameter('persoVis', ExportV2Modele::VISIBILITE_PERSONNEL)
                ->setParameter('user', $user);
        } else {
            $qb->where('m.visibilite = :etabVis')
                ->setParameter('etabVis', ExportV2Modele::VISIBILITE_ETABLISSEMENT);
        }

        /** @var list<ExportV2Modele> $results */
        $results = $qb->getQuery()->getResult();

        return $results;
    }

    public function findOneByCode(string $code): ?ExportV2Modele
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        return $this->findOneBy(['code' => $trimmed]);
    }
}
