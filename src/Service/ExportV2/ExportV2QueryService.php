<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Repository\DpeParcoursRepository;
use App\Repository\ElementConstitutifRepository;
use App\Repository\FicheMatiereRepository;
use App\Service\ExportV2\Dto\ExportV2Filter;

final readonly class ExportV2QueryService
{
    public function __construct(
        private DpeParcoursRepository        $dpeParcoursRepository,
        private ElementConstitutifRepository $elementConstitutifRepository,
        private FicheMatiereRepository       $ficheMatiereRepository,
    )
    {
    }

    /**
     * @return list<DpeParcours>
     */
    public function findDpeParcours(
        CampagneCollecte $campagneCollecte,
        ExportV2Filter   $filter,
        bool             $applySelectedRowFilter = true,
    ): array
    {
        $isScoped = in_array($filter->composanteScope, [ExportV2Filter::SCOPE_CURRENT, ExportV2Filter::SCOPE_SELECTED], true);
        if ($isScoped && $filter->composanteIds === []) {
            return [];
        }

        $qb = $this->dpeParcoursRepository->createQueryBuilder('dp')
            ->innerJoin('dp.parcours', 'p')
            ->innerJoin('p.formation', 'f')
            ->leftJoin('f.composantePorteuse', 'cp')
            ->leftJoin('f.typeDiplome', 'td')
            ->leftJoin('f.mention', 'm')
            ->leftJoin('p.localisation', 'loc')
            ->leftJoin('p.ville', 'v')
            ->leftJoin('f.responsableMention', 'rm')
            ->leftJoin('f.coResponsable', 'crm')
            ->leftJoin('p.respParcours', 'rp')
            ->leftJoin('p.coResponsable', 'crp')
            ->addSelect('p', 'f', 'cp', 'td', 'm', 'loc', 'v', 'rm', 'crm', 'rp', 'crp')
            ->where('dp.campagneCollecte = :campagne')
            ->setParameter('campagne', $campagneCollecte);

        if ($isScoped) {
            $qb->andWhere('cp.id IN (:composanteIds)')
                ->setParameter('composanteIds', $filter->composanteIds);
        }

        if ($filter->formationIds !== []) {
            $qb->andWhere('f.id IN (:formationIds)')
                ->setParameter('formationIds', $filter->formationIds);
        }

        if ($filter->parcoursIds !== []) {
            $qb->andWhere('p.id IN (:parcoursIds)')
                ->setParameter('parcoursIds', $filter->parcoursIds);
        }

        if ($applySelectedRowFilter && $filter->selectedDpeIds !== []) {
            $qb->andWhere('dp.id IN (:selectedDpeIds)')
                ->setParameter('selectedDpeIds', $filter->selectedDpeIds);
        }

        if ($filter->typeDiplomeIds !== []) {
            $qb->andWhere('td.id IN (:typeDiplomeIds)')
                ->setParameter('typeDiplomeIds', $filter->typeDiplomeIds);
        }

        /** @var list<DpeParcours> $results */
        $results = $qb->getQuery()->getResult();

        $filtered = [];
        $search = $filter->search !== null ? mb_strtolower($filter->search) : null;

        foreach ($results as $dpeParcours) {
            $parcours = $dpeParcours->getParcours();
            $formation = $parcours?->getFormation();
            if (!$parcours instanceof Parcours || $formation === null) {
                continue;
            }

            if ($filter->etatOuverture === 'ouvert' && $dpeParcours->isNonOuvert()) {
                continue;
            }
            if ($filter->etatOuverture === 'non_ouvert' && $dpeParcours->isOuvert()) {
                continue;
            }

            if ($filter->etatValidation !== null) {
                $etatValidation = $dpeParcours->getEtatValidation();
                if ((int)($etatValidation[$filter->etatValidation] ?? 0) !== 1) {
                    continue;
                }
            }

            if ($filter->alternanceOnly && !$parcours->isAlternance()) {
                continue;
            }

            if ($search !== null) {
                $haystack = mb_strtolower(implode(' ', [
                    $formation->getComposantePorteuse()?->getLibelle() ?? '',
                    $formation->getTypeDiplome()?->getLibelle() ?? '',
                    $formation->getDisplay() ?? '',
                    $parcours->getLibelle() ?? '',
                    $parcours->getSigle() ?? '',
                    $formation->getSigle() ?? '',
                ]));
                if (!str_contains($haystack, $search)) {
                    continue;
                }
            }

            $filtered[] = $dpeParcours;
        }

        usort($filtered, static function (DpeParcours $a, DpeParcours $b): int {
            $pa = $a->getParcours();
            $pb = $b->getParcours();
            $fa = $pa?->getFormation();
            $fb = $pb?->getFormation();

            return [
                    $fa?->getComposantePorteuse()?->getLibelle() ?? '',
                    $fa?->getTypeDiplome()?->getLibelle() ?? '',
                    $fa?->getDisplay() ?? '',
                    $pa?->isParcoursDefaut() ? '' : ($pa?->getLibelle() ?? ''),
                ] <=> [
                    $fb?->getComposantePorteuse()?->getLibelle() ?? '',
                    $fb?->getTypeDiplome()?->getLibelle() ?? '',
                    $fb?->getDisplay() ?? '',
                    $pb?->isParcoursDefaut() ? '' : ($pb?->getLibelle() ?? ''),
                ];
        });

        return $filtered;
    }

    /**
     * @return array{
     *     formations: list<array{id: int, label: string}>,
     *     parcours: list<array{id: int, label: string, formationId: int}>
     * }
     */
    public function findScopeChoices(CampagneCollecte $campagneCollecte, ExportV2Filter $filter): array
    {
        $isScoped = in_array($filter->composanteScope, [ExportV2Filter::SCOPE_CURRENT, ExportV2Filter::SCOPE_SELECTED], true);
        if ($isScoped && $filter->composanteIds === []) {
            return ['formations' => [], 'parcours' => []];
        }

        $qb = $this->dpeParcoursRepository->createQueryBuilder('dp')
            ->innerJoin('dp.parcours', 'p')
            ->innerJoin('p.formation', 'f')
            ->leftJoin('f.composantePorteuse', 'cp')
            ->leftJoin('f.typeDiplome', 'td')
            ->leftJoin('f.mention', 'm')
            ->addSelect('p', 'f', 'cp', 'td', 'm')
            ->where('dp.campagneCollecte = :campagne')
            ->setParameter('campagne', $campagneCollecte);

        if ($isScoped) {
            $qb->andWhere('cp.id IN (:composanteIds)')
                ->setParameter('composanteIds', $filter->composanteIds);
        }

        /** @var list<DpeParcours> $dpes */
        $dpes = $qb->getQuery()->getResult();

        $formationsMap = [];
        $parcoursMap = [];
        $selectedFormationIds = $filter->formationIds;

        foreach ($dpes as $dpe) {
            $parcours = $dpe->getParcours();
            $formation = $parcours?->getFormation();
            if (!$parcours instanceof Parcours || !$formation instanceof Formation) {
                continue;
            }

            $formationId = $formation->getId();
            $parcoursId = $parcours->getId();
            if ($formationId === null || $parcoursId === null) {
                continue;
            }

            $tdLabel = $formation->getTypeDiplome()?->getLibelleCourt() ?: ($formation->getTypeDiplome()?->getLibelle() ?? '');
            $compLabel = $formation->getComposantePorteuse()?->getSigle() ?: ($formation->getComposantePorteuse()?->getLibelle() ?? '');
            $formationDisplay = trim(($tdLabel !== '' ? $tdLabel . ' ' : '') . ($formation->getDisplay() ?? ''));
            $formationLabel = $compLabel !== '' ? sprintf('%s (%s)', $formationDisplay, $compLabel) : $formationDisplay;

            $formationsMap[$formationId] = [
                'id' => $formationId,
                'label' => $formationLabel,
            ];

            if ($selectedFormationIds !== [] && !in_array($formationId, $selectedFormationIds, true)) {
                continue;
            }

            $parcoursLibelle = $parcours->isParcoursDefaut() ? 'Sans parcours' : $parcours->getDisplay();
            $parcoursMap[$parcoursId] = [
                'id' => $parcoursId,
                'label' => sprintf('%s — %s', $formationDisplay, $parcoursLibelle),
                'formationId' => $formationId,
            ];
        }

        $formations = array_values($formationsMap);
        usort($formations, static fn(array $a, array $b): int => $a['label'] <=> $b['label']);

        $parcours = array_values($parcoursMap);
        usort($parcours, static fn(array $a, array $b): int => $a['label'] <=> $b['label']);

        return [
            'formations' => $formations,
            'parcours' => $parcours,
        ];
    }

    /**
     * @param list<DpeParcours> $dpeParcoursList
     *
     * @return list<ElementConstitutif>
     */
    public function findElementsConstitutifsForDpeParcours(array $dpeParcoursList): array
    {
        $parcoursIds = [];
        foreach ($dpeParcoursList as $dpeParcours) {
            $id = $dpeParcours->getParcours()?->getId();
            if ($id !== null) {
                $parcoursIds[$id] = $id;
            }
        }

        if ($parcoursIds === []) {
            return [];
        }

        /** @var list<ElementConstitutif> $ecs */
        $ecs = $this->elementConstitutifRepository->createQueryBuilder('ec')
            ->innerJoin('ec.parcours', 'p')
            ->innerJoin('p.formation', 'f')
            ->leftJoin('f.composantePorteuse', 'cp')
            ->leftJoin('f.typeDiplome', 'td')
            ->leftJoin('f.mention', 'm')
            ->leftJoin('ec.ue', 'ue')
            ->leftJoin('ue.semestre', 's')
            ->leftJoin('ec.ficheMatiere', 'fm')
            ->leftJoin('fm.responsableFicheMatiere', 'rfm')
            ->leftJoin('ec.typeEc', 'te')
            ->leftJoin('ec.natureUeEc', 'nat')
            ->addSelect('p', 'f', 'cp', 'td', 'm', 'ue', 's', 'fm', 'rfm', 'te', 'nat')
            ->where('p.id IN (:parcoursIds)')
            ->setParameter('parcoursIds', array_values($parcoursIds))
            ->orderBy('cp.libelle', 'ASC')
            ->addOrderBy('td.libelle', 'ASC')
            ->addOrderBy('p.libelle', 'ASC')
            ->addOrderBy('s.ordre', 'ASC')
            ->addOrderBy('ue.ordre', 'ASC')
            ->addOrderBy('ec.ordre', 'ASC')
            ->getQuery()
            ->getResult();

        return $ecs;
    }

    /**
     * @return list<FicheMatiere>
     */
    public function findFichesMatieres(CampagneCollecte $campagneCollecte, ExportV2Filter $filter): array
    {
        $isScoped = in_array($filter->composanteScope, [ExportV2Filter::SCOPE_CURRENT, ExportV2Filter::SCOPE_SELECTED], true);
        if ($isScoped && $filter->composanteIds === []) {
            return [];
        }

        $qb = $this->ficheMatiereRepository->createQueryBuilder('fm')
            ->leftJoin('fm.parcours', 'p')
            ->leftJoin('p.formation', 'f')
            ->leftJoin('f.composantePorteuse', 'cp')
            ->leftJoin('f.typeDiplome', 'td')
            ->leftJoin('f.mention', 'm')
            ->leftJoin('fm.typeDiplome', 'fmtd')
            ->leftJoin('fm.responsableFicheMatiere', 'rfm')
            ->leftJoin('fm.composante', 'fmc')
            ->addSelect('p', 'f', 'cp', 'td', 'm', 'fmtd', 'rfm')
            ->where('fm.campagneCollecte = :campagne')
            ->setParameter('campagne', $campagneCollecte)
            ->orderBy('fm.libelle', 'ASC')
            ->distinct();

        if ($isScoped) {
            $qb->andWhere('(cp.id IN (:composanteIds) OR fmc.id IN (:composanteIds))')
                ->setParameter('composanteIds', $filter->composanteIds);
        }

        if ($filter->formationIds !== []) {
            $qb->andWhere('f.id IN (:formationIds)')
                ->setParameter('formationIds', $filter->formationIds);
        }

        if ($filter->parcoursIds !== []) {
            $qb->andWhere('p.id IN (:parcoursIds)')
                ->setParameter('parcoursIds', $filter->parcoursIds);
        }

        if ($filter->typeDiplomeIds !== []) {
            $qb->andWhere('(td.id IN (:typeDiplomeIds) OR fmtd.id IN (:typeDiplomeIds))')
                ->setParameter('typeDiplomeIds', $filter->typeDiplomeIds);
        }

        /** @var list<FicheMatiere> $fiches */
        $fiches = $qb->getQuery()->getResult();

        if ($filter->search === null) {
            return $fiches;
        }

        $search = mb_strtolower($filter->search);
        $filtered = [];
        foreach ($fiches as $fiche) {
            $haystack = mb_strtolower(implode(' ', [
                $fiche->getLibelle() ?? '',
                $fiche->getSigle() ?? '',
                $fiche->getParcours()?->getLibelle() ?? '',
                $fiche->getParcours()?->getFormation()?->getDisplay() ?? '',
            ]));
            if (str_contains($haystack, $search)) {
                $filtered[] = $fiche;
            }
        }

        return $filtered;
    }
}
