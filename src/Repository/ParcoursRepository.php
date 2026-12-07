<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Repository/ParcoursRepository.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 02/02/2023 18:32
 */

namespace App\Repository;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\User;
use App\Enums\TypeModificationDpeEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Parcours>
 *
 * @method Parcours|null find($id, $lockMode = null, $lockVersion = null)
 * @method Parcours|null findOneBy(array $criteria, array $orderBy = null)
 * @method Parcours[]    findAll()
 * @method Parcours[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ParcoursRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Parcours::class);
    }

    public function save(Parcours $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Parcours $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByFormation(Formation $formation): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.formation = :formation')
            ->setParameter('formation', $formation)
            ->orderBy('p.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByTypeValidation(CampagneCollecte $campagneCollecte, mixed $typeValidation): array
    {
        $query = $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->innerJoin('p.formation', 'f')
            ->andWhere("JSON_CONTAINS(dp.etatValidation, :etatDpe) = 1")
            ->setParameter('etatDpe', json_encode([$typeValidation => 1]))
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte);

        return $query->getQuery()
            ->getResult();
    }

    public function findByTypeValidationAttenteCfvu(CampagneCollecte $campagneCollecte, mixed $typeValidation): array
    {
        $query = $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->innerJoin('p.formation', 'f')
            ->andWhere("JSON_CONTAINS(dp.etatValidation, :etatDpe) = 1")
            ->andWhere('dp.etatReconduction = :etatReconduction')
            ->orWhere('dp.etatReconduction = :etatReconduction2')
            ->setParameter('etatDpe', json_encode([$typeValidation => 1]))
            ->setParameter('etatReconduction', TypeModificationDpeEnum::MODIFICATION_MCCC)
            ->setParameter('etatReconduction2', TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE)
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte);

        return $query->getQuery()
            ->getResult();
    }



    public function findParcours(CampagneCollecte $campagneCollecte, array $options): array
    {
        $qb = $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->where('p.libelle <> :libelle')
            ->setParameter('libelle', Parcours::PARCOURS_DEFAUT)
            ->innerJoin('p.formation', 'f')
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte);

        foreach ($options as $sort => $direction) {
            if ($sort === 'recherche' && $direction !== '') {
                $qb->andWhere('p.libelle LIKE :recherche OR p.sigle LIKE :recherche')
                    ->setParameter('recherche', '%' . $direction . '%');
            } elseif ($sort === 'composante') {
                $qb->innerJoin('f.composantePorteuse', 'c')
                    ->addOrderBy('c.libelle', $direction);
            } elseif ($sort === 'mention') {
                $qb->leftJoin(Mention::class, 'm', 'WITH', 'f.mention = m.id');
                $qb->addOrderBy(
                    'CASE
                            WHEN f.mention IS NOT NULL THEN m.libelle
                            WHEN f.mentionTexte IS NOT NULL THEN f.mentionTexte
                            ELSE f.mentionTexte
                            END',
                    $direction
                );
            } else {
                $validSortFields = ['libelle', 'sigle', 'typeParcours']; // Règle un crash qui arrive parfois quand on supprime ce que l'on a écrit dans la recherche de parcours.
                if (in_array($sort, $validSortFields)) {
                    $qb->addOrderBy('p.' . $sort, $direction);
                }
            }
        }

        return $qb->getQuery()->getResult();
    }

    public function findRespOtherParcoursInFormation(Parcours $parcours, User $user): array
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.formation', 'f')
            ->andWhere('f = :formation')
            ->andWhere('p.respParcours = :user')
            ->andWhere('p.id <> :parcours')
            ->setParameter('formation', $parcours->getFormation())
            ->setParameter('user', $user)
            ->setParameter('parcours', $parcours)
            ->getQuery()
            ->getResult();
    }

    public function findAllParcoursId(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p.id')
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAllParcours(): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.formation', 'f')
            ->select('p.id', 'f.id as formation_id')
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAllParcoursForDpe(CampagneCollecte $campagneCollecte): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->where('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte)
            ->getQuery()
            ->getResult();
    }

    public function findByTypeValidationAttenteCfvuAndComposante(CampagneCollecte $campagneCollecte, string $typeValidation, Composante|int $composante): array
    {
        if (!is_int($composante)) {
            $composante = $composante->getId();
        }

        $query = $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->innerJoin('p.formation', 'f')
            ->andWhere('f.composantePorteuse = :composante')
            ->andWhere("JSON_CONTAINS(dp.etatValidation, :etatDpe) = 1")
            ->andWhere('dp.etatReconduction = :etatReconduction')
            ->orWhere('dp.etatReconduction = :etatReconduction2')
            ->setParameter('etatDpe', json_encode([$typeValidation => 1]))
            ->setParameter('composante', $composante)
            ->setParameter('etatReconduction', TypeModificationDpeEnum::MODIFICATION_MCCC)
            ->setParameter('etatReconduction2', TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE)
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte);

        return $query->getQuery()
            ->getResult();
    }

    public function findByComposanteTypeValidation(Composante $composante,
                                                   CampagneCollecte $campagneCollecte,
                                                   string $typeValidation): array
    {
        $query = $this->createQueryBuilder('p')
            ->innerJoin('p.formation', 'f')
            ->innerJoin(Composante::class, 'c', 'WITH', 'f.composantePorteuse = c.id')
            ->leftJoin('p.dpeParcours', 'dp')
            ->addSelect('dp')
            ->andWhere('c.id = :composante')
            ->andWhere("JSON_CONTAINS(dp.etatValidation, :etatDpe) = 1")
            ->setParameter('etatDpe', json_encode([$typeValidation => 1]))
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->setParameter('campagneCollecte', $campagneCollecte)
            ->setParameter('composante', $composante);


        return $query->getQuery()
            ->getResult();
    }

    /**
     * Textes des parcours de la campagne pour la recherche plein texte (une ligne par parcours et DPE).
     *
     * @return list<array<string, mixed>>
     */
    public function findPourRechercheTexte(CampagneCollecte $campagne): array
    {
        return $this->createQueryBuilder('p')
            ->select([
                'p.id AS parcours_id', 'p.libelle AS parcours_libelle', 'p.sigle AS parcours_sigle',
                'p.typeParcours AS type_parcours', 'p.objectifsParcours', 'p.poursuitesEtudes',
                'p.contenuFormation', 'p.resultatsAttendus',
                'f.slug AS formation_slug', 'f.sigle AS formation_sigle', 'f.mentionTexte AS formation_mention_texte',
                'f.contenuFormation AS formation_contenu', 'f.resultatsAttendus AS formation_resultats_attendus',
                'f.objectifsFormation AS formation_objectifs',
                'm.libelle AS mention_libelle', 'td.libelle AS type_diplome_libelle',
            ])
            ->join('p.formation', 'f')
            ->join('p.dpeParcours', 'dpe')
            ->leftJoin('f.mention', 'm')
            ->leftJoin('f.typeDiplome', 'td')
            ->andWhere('dpe.campagneCollecte = :campagne')
            ->setParameter('campagne', $campagne)
            ->getQuery()
            ->getResult();
    }

    public function findByCampagneCollecte(CampagneCollecte $getCampagneCollecte): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->andWhere('p.libelle <> :libelle')
            ->setParameter('libelle', Parcours::PARCOURS_DEFAUT)
            ->setParameter('campagneCollecte', $getCampagneCollecte)
            ->orderBy('p.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int, Composante> $composantes
     * @return array<int, Parcours>
     */
    public function findByCampagneAndComposantes(CampagneCollecte $campagneCollecte, array $composantes): array
    {
        if ($composantes === []) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->join('p.dpeParcours', 'dp')
            ->leftJoin('p.formation', 'f')
            ->leftJoin('p.composanteInscription', 'ci')
            ->andWhere('dp.campagneCollecte = :campagneCollecte')
            ->andWhere('p.libelle <> :libelle')
            ->andWhere('(f.composantePorteuse IN (:composantes) OR ci IN (:composantes))')
            ->setParameter('libelle', Parcours::PARCOURS_DEFAUT)
            ->setParameter('campagneCollecte', $campagneCollecte)
            ->setParameter('composantes', $composantes)
            ->orderBy('p.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findFromAnneeUniversitaire(int $idCampagneCollecte) : array {
        $qb = $this->createQueryBuilder('parcours');

        $subqueryCheck = $this->createQueryBuilder('p')
            ->select('pCopie.id')
            ->join('p.parcoursOrigineCopie', 'pCopie');


        return $qb->select('DISTINCT parcours.id')
            ->join('parcours.dpeParcours', 'dpeP')
            ->join('dpeP.campagneCollecte', 'campC')
            ->andWhere('campC.id = :idCampagne')
            ->andWhere(
                $qb->expr()->notIn(
                    'parcours.id', $subqueryCheck->getDQL()
                )
            )
            ->setParameter(':idCampagne', $idCampagneCollecte)
            ->getQuery()
            ->getResult();
    }

    public function findParcoursDeBaseAlternance(string $libelle, int $idCampagneCollecte): array
    {
        $qb = $this->createQueryBuilder('p');

        return $qb
            ->join('p.dpeParcours', 'dpeP')
            ->join('dpeP.campagneCollecte', 'campC')
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->neq('p.typeParcours', ':typeAlternance'),
                    $qb->expr()->isNull('p.typeParcours')
                )
            )
            ->andWhere("p.libelle = :libelle")
            ->andWhere('campC.id = :idCampagne')
            ->setParameter(':libelle', $libelle)
            ->setParameter(':idCampagne', $idCampagneCollecte)
            ->setParameter(':typeAlternance', 'alternance')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array Ordre des semestres non dispensés ou manquant - ex: [1, 2, 3, 4]
     */
    public function findParcoursAlternanceHasMissingSemestre(Parcours $parcours) : array {
        // semestre 1 & 2 non dispensés ou absents
        $subQuery1 = $this->createQueryBuilder('p1');
        $subQuery1 = $subQuery1->select('p1.id')
            ->leftJoin('p1.semestreParcours', 'sp1')
            ->leftJoin('sp1.semestre', 'sem1')
            ->andWhere(
                $subQuery1->expr()->orX(
                    $subQuery1->expr()->andX(
                        $subQuery1->expr()->in('sem1.ordre', ':ordre1ou2'),
                        $subQuery1->expr()->eq('sem1.nonDispense', ':nonDispenseFlag')
                    ),
                    $subQuery1->expr()->andX(
                        $subQuery1->expr()->in('sem1.ordre', ':ordre1ou2'),
                        $subQuery1->expr()->isNull('sp1')
                    )
                )
            )
            ->andWhere('p1.id = :parcoursId')
            ->setParameter(':ordre1ou2', [1, 2])
            ->setParameter(':nonDispenseFlag', 1)
            ->setParameter(':parcoursId', $parcours->getId())
            ->getQuery()
            ->getResult();


        // semestre 3 ou 4 non dispensés
        $subQuery2 = $this->createQueryBuilder('p2');
        $subQuery2 = $subQuery2->select('p2.id')
            ->leftJoin('p2.semestreParcours', 'sp2')
            ->leftJoin('sp2.semestre', 'sem2')
            ->andWhere(
                $subQuery2->expr()->orX(
                    $subQuery2->expr()->andX(
                        $subQuery2->expr()->in('sem2.ordre', ':ordre3ou4'),
                        $subQuery2->expr()->eq('sem2.nonDispense', ':nonDispenseFlag')
                    ),
                    $subQuery2->expr()->andX(
                        $subQuery2->expr()->in('sem2.ordre', ':ordre3ou4'),
                        $subQuery2->expr()->isNull('sp2')
                    )
                )
            )->andWhere('p2.id= :parcoursId')
            ->setParameter(':ordre3ou4', [3, 4])
            ->setParameter(':nonDispenseFlag', 1)
            ->setParameter(':parcoursId', $parcours->getId())
            ->getQuery()
            ->getResult();


        $result = [];
        if(in_array($parcours->getId(), array_merge(...$subQuery1))) {
            $result[] = 1;
            $result[] = 2;
        }

        if(in_array($parcours->getId(), array_merge(...$subQuery2))) {
            $result[] = 3;
            $result[] = 4;
        }

        return $result;
    }

    public function findAllByCampagneCollecte(CampagneCollecte $campagneC): array
    {
        return $this->createQueryBuilder("p")
            ->join('p.dpeParcours', 'dpe')
            ->join('dpe.campagneCollecte', 'camp')
            ->andWhere('camp.id = :idCampagne')
            ->setParameter(':idCampagne', $campagneC->getId())
            ->getQuery()
            ->getResult();
    }

    public function findByNomComplet(string $keyword, int $campagneId): array
    {
        $qb = $this->createQueryBuilder('p');
        return $qb
            ->select(
                [
                    'p.id AS id_parcours', 
                    'p.libelle AS nom_parcours', 
                    'm.libelle AS nom_formation', 
                    'td.libelle AS nom_type_diplome'
                ]
            )
            ->join('p.formation', 'f')
            ->join('f.mention', 'm')
            ->join('f.typeDiplome', 'td')
            ->join('p.dpeParcours', 'dpe')
            ->join('dpe.campagneCollecte', 'camp')
            ->where(
                $qb->expr()->andX(
                    $qb->expr()->orX(
                        'p.libelle LIKE :keyword',
                        'm.libelle LIKE :keyword',
                        'td.libelle LIKE :keyword'
                    ),
                    $qb->expr()->eq('camp.id', ':campagneId')
                )
            )
            ->setParameter(':keyword', '%' . $keyword . '%')
            ->setParameter(':campagneId', $campagneId)
            ->getQuery()
            ->getResult();
    }

    public function findAllByDisplayName(string $displayName, int $campagneCollecteId){
        $result = $this->createQueryBuilder('p');

        $patternLibelle = $result->expr()->concat(
            'td.libelle', 
            $result->expr()->literal(' - '),
            'm.libelle',
            $result->expr()->literal(' '),
            "COALESCE(CONCAT('(', f.sigle, ')'), '')",
            $result->expr()->literal(' - '),
            'p.libelle', 
            "COALESCE(CONCAT(' (', p.sigle, ')'), '')", 
        );

        $patternLibelleUpper = $result->expr()->concat(
            'UPPER(td.libelle)', 
            $result->expr()->literal(' - '),
            'UPPER(m.libelle)',
            $result->expr()->literal(' '),
            $result->expr()->literal('('),
            "UPPER(COALESCE(f.sigle, ''))",
            $result->expr()->literal(')'),
            $result->expr()->literal(' - '),
            'UPPER(p.libelle)', 
            $result->expr()->literal(' '),
            $result->expr()->literal('('),
            "UPPER(COALESCE(p.sigle, ''))", 
            $result->expr()->literal(')'),
        );

        $result = $result
            ->select('DISTINCT p.id AS id, p.typeParcours AS typeParcours')
            ->addSelect($patternLibelle . ' AS libelle')
            ->join('p.formation', 'f')
            ->join('f.typeDiplome', 'td')
            ->join('f.mention', 'm')
            ->join('p.dpeParcours', 'dpe')
            ->where($result->expr()->like($patternLibelleUpper, 'UPPER(:displayName)'))
            ->andWhere('dpe.campagneCollecte = :campagneCollecte')
            ->setParameter(':displayName', '%' . $displayName . '%')
            ->setParameter(':campagneCollecte', $campagneCollecteId)
            ->orderBy('libelle', 'ASC');


        return $result->getQuery()->getResult();

    }

    public function findByIdAndCampagneCollecte(array|string $idArray, int $idCampagne){
        $qb = $this->createQueryBuilder('p');

        $qb = $qb->select('p.id AS parcours_id')
            ->join('p.dpeParcours', 'dpe')
            ->join('dpe.campagneCollecte', 'campagne')
            ->where('campagne.id = :idCampagne')
            ->setParameter(':idCampagne', $idCampagne);

        if($idArray === 'all'){
            $qb = $qb->andWhere(
                $qb->expr()->like('p.id', ':wildcardAll')
            )->setParameter(':wildcardAll', '%');
        }
        elseif (is_array($idArray)){
            $qb = $qb->andWhere(
                $qb->expr()->in('p.id', ':idArray')
            )->setParameter(':idArray', $idArray);
        }

        return $qb->getQuery()->getResult();
    }

    public function findMaxNumberOfComposanteForRange(array|string $idArray, int $idCampagne){
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(DISTINCT comp.id)')
            ->join('p.formation', 'f')
            ->join('f.composantesInscription', 'comp')
            ->join('p.dpeParcours', 'dpe')
            ->join('dpe.campagneCollecte', 'campagne')
            ->where('campagne.id = :idCampagne')
            ->groupBy('p.id')
            ->setParameter(':idCampagne', $idCampagne);

        if($idArray === 'all'){
            $qb = $qb->andWhere(
                $qb->expr()->like('p.id', ':wildcardAll')
            )->setParameter(':wildcardAll', '%');
        }
        elseif (is_array($idArray)){
            $qb = $qb->andWhere(
                $qb->expr()->in('p.id', ':idArray')
            )->setParameter(':idArray', $idArray);
        }

        return max(
            array_merge(...$qb->getQuery()->getResult())
        );

    }

    /**
     * @return array{total: int, count_with_text: int, count_without_text: int, count_auto: int, count_manuel: int, count_both: int}
     */
    public function getStatsDescriptifsByCampagne(?CampagneCollecte $campagne): array
    {
        if ($campagne === null) {
            return [
                'total' => 0,
                'count_with_text' => 0,
                'count_without_text' => 0,
                'count_auto' => 0,
                'count_manuel' => 0,
                'count_both' => 0,
            ];
        }

        $qb = $this->createQueryBuilder('p')
            ->select(
                'COUNT(DISTINCT p.id) AS total',
                "COUNT(DISTINCT CASE WHEN (p.descriptifHautPageAutomatique IS NOT NULL AND TRIM(p.descriptifHautPageAutomatique) != '') OR (p.descriptifHautPage IS NOT NULL AND TRIM(p.descriptifHautPage) != '') THEN p.id ELSE NULL END) AS count_with_text",
                "COUNT(DISTINCT CASE WHEN p.descriptifHautPageAutomatique IS NOT NULL AND TRIM(p.descriptifHautPageAutomatique) != '' THEN p.id ELSE NULL END) AS count_auto",
                "COUNT(DISTINCT CASE WHEN p.descriptifHautPage IS NOT NULL AND TRIM(p.descriptifHautPage) != '' THEN p.id ELSE NULL END) AS count_manuel",
                "COUNT(DISTINCT CASE WHEN (p.descriptifHautPageAutomatique IS NOT NULL AND TRIM(p.descriptifHautPageAutomatique) != '') AND (p.descriptifHautPage IS NOT NULL AND TRIM(p.descriptifHautPage) != '') THEN p.id ELSE NULL END) AS count_both"
            )
            ->leftJoin('p.dpeParcours', 'dp')
            ->leftJoin('p.formation', 'f')
            ->andWhere('(dp.campagneCollecte = :campagne OR f.dpe = :campagne)')
            ->setParameter('campagne', $campagne);

        $result = $qb->getQuery()->getOneOrNullResult();
        $total = (int)($result['total'] ?? 0);
        $withText = (int)($result['count_with_text'] ?? 0);

        return [
            'total' => $total,
            'count_with_text' => $withText,
            'count_without_text' => max(0, $total - $withText),
            'count_auto' => (int)($result['count_auto'] ?? 0),
            'count_manuel' => (int)($result['count_manuel'] ?? 0),
            'count_both' => (int)($result['count_both'] ?? 0),
        ];
    }

    /**
     * @return list<Parcours>
     */
    public function findForDescriptifsByCampagne(CampagneCollecte $campagne): array
    {
        return $this->createQueryBuilder('p')
            ->distinct()
            ->addSelect('f', 'cp', 'td', 'm', 'loc', 'v')
            ->leftJoin('p.dpeParcours', 'dp')
            ->leftJoin('p.formation', 'f')
            ->leftJoin('f.composantePorteuse', 'cp')
            ->leftJoin('f.typeDiplome', 'td')
            ->leftJoin('f.mention', 'm')
            ->leftJoin('p.localisation', 'loc')
            ->leftJoin('p.ville', 'v')
            ->andWhere('(dp.campagneCollecte = :campagne OR f.dpe = :campagne)')
            ->setParameter('campagne', $campagne)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{total: int, count_with_link: int, count_without_link: int, percent: float}
     */
    public function getStatsLiensCourtsByCampagne(?CampagneCollecte $campagne): array
    {
        if ($campagne === null) {
            return [
                'total' => 0,
                'count_with_link' => 0,
                'count_without_link' => 0,
                'percent' => 0.0,
            ];
        }

        $qb = $this->createQueryBuilder('p')
            ->select(
                'COUNT(DISTINCT p.id) AS total',
                "COUNT(DISTINCT CASE WHEN p.lienCourt IS NOT NULL AND TRIM(p.lienCourt) != '' THEN p.id ELSE NULL END) AS count_with_link"
            )
            ->leftJoin('p.dpeParcours', 'dp')
            ->leftJoin('p.formation', 'f')
            ->andWhere('dp.campagneCollecte = :campagne OR f.dpe = :campagne')
            ->setParameter('campagne', $campagne);

        $result = $qb->getQuery()->getOneOrNullResult();
        $total = (int)($result['total'] ?? 0);
        $withLink = (int)($result['count_with_link'] ?? 0);
        $withoutLink = max(0, $total - $withLink);
        $percent = $total > 0 ? round(($withLink / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'count_with_link' => $withLink,
            'count_without_link' => $withoutLink,
            'percent' => $percent,
        ];
    }
}

