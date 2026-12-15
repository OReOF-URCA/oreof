<?php

declare(strict_types=1);

namespace App\DataTable\Helper;

use App\Entity\CampagneCollecte;
use App\Enums\TypeModificationDpeEnum;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Filter\ChoiceFilter;

/**
 * Helper partagé pour le ciblage par campagne et le filtrage par état d'ouverture des parcours.
 */
final class ParcoursOuvertureFilterHelper
{
    public static function createFilter(): ChoiceFilter
    {
        return ChoiceFilter::new('etatOuverture')
            ->label("État d'ouverture")
            ->options([
                'Tous les parcours' => 'all',
                'Ouverts' => 'open',
                'Non ouverts / Fermés' => 'closed',
            ])
            ->query(static function (QueryBuilder $qb, mixed $value): void {
                if ($value === 'open') {
                    $qb->andWhere('(filter_dp.id IS NULL OR filter_dp.etatReconduction IS NULL OR filter_dp.etatReconduction NOT IN (:etatsFermes))')
                        ->andWhere('(filter_form.etatReconduction IS NULL OR filter_form.etatReconduction NOT IN (:etatsFermes))')
                        ->setParameter('etatsFermes', TypeModificationDpeEnum::etatsFermes());
                } elseif ($value === 'closed') {
                    $qb->andWhere('((filter_dp.id IS NOT NULL AND filter_dp.etatReconduction IN (:etatsFermes)) OR filter_form.etatReconduction IN (:etatsFermes))')
                        ->setParameter('etatsFermes', TypeModificationDpeEnum::etatsFermes());
                }
            });
    }

    public static function applyCampagneScope(QueryBuilder $qb, string $rootAlias, ?CampagneCollecte $campagne): void
    {
        $qb->leftJoin(
            sprintf('%s.dpeParcours', $rootAlias),
            'filter_dp',
            Join::WITH,
            'filter_dp.campagneCollecte = :filterCampagne'
        )
            ->leftJoin(sprintf('%s.formation', $rootAlias), 'filter_form')
            ->andWhere('(filter_dp.id IS NOT NULL OR filter_form.dpe = :filterCampagne)')
            ->setParameter('filterCampagne', $campagne);
    }
}
