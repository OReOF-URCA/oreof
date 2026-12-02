<?php

declare(strict_types=1);

namespace App\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\Column\SearchableTemplateColumn;
use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Enums\TypeModificationDpeEnum;
use App\Repository\CampagneCollecteRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Enum\ActionsAlignment;
use Pentiminax\UX\DataTables\Enum\Icon;
use Pentiminax\UX\DataTables\Filter\ChoiceFilter;
use Pentiminax\UX\DataTables\Filter\TextFilter;
use Pentiminax\UX\DataTables\Model\Actions;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Filters;

#[AsDataTable(Parcours::class)]
final class PilotageParcoursDescriptifDataTable extends AbstractAppDataTable
{
    public function __construct(
        private readonly DataUserSession            $dataUserSession,
        private readonly CampagneCollecteRepository $campagneCollecteRepository,
    )
    {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return parent::configureDataTable($table)
            ->pageLength(25)
            ->order([['name' => 'libelle', 'dir' => 'asc']]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(
                TextFilter::new('libelle')->label('Parcours')
            )
            ->add(
                ChoiceFilter::new('campagne')
                    ->label('Campagne de collecte')
                    ->entity(
                        class: CampagneCollecte::class,
                        label: 'libelle',
                        orderBy: ['id' => 'DESC']
                    )
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value) {
                            $qb->setParameter('filterCampagne', $value);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('formation.composantePorteuse')
                    ->label('Composante')
                    ->entity(
                        class: Composante::class,
                        label: 'libelle',
                        orderBy: ['libelle' => 'ASC']
                    )
            )
            ->add(
                ChoiceFilter::new('typeDescriptif')
                    ->label('Type de descriptif')
                    ->options([
                        'Tous les parcours' => 'all',
                        'Avec texte (au moins un)' => 'with_text',
                        'Sans texte' => 'without_text',
                        'Avec descriptif manuel' => 'with_manuel',
                        'Avec descriptif automatique' => 'with_auto',
                        'Descriptif manuel uniquement' => 'manuel_only',
                        'Descriptif automatique uniquement' => 'auto_only',
                        'Les deux descriptifs renseignés' => 'both',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        $rootAlias = $qb->getRootAliases()[0];
                        if ($value === 'with_text') {
                            $qb->andWhere(sprintf(
                                "((%s.descriptifHautPage IS NOT NULL AND TRIM(%s.descriptifHautPage) != '') OR (%s.descriptifHautPageAutomatique IS NOT NULL AND TRIM(%s.descriptifHautPageAutomatique) != ''))",
                                $rootAlias,
                                $rootAlias,
                                $rootAlias,
                                $rootAlias
                            ));
                        } elseif ($value === 'without_text') {
                            $qb->andWhere(sprintf(
                                "((%s.descriptifHautPage IS NULL OR TRIM(%s.descriptifHautPage) = '') AND (%s.descriptifHautPageAutomatique IS NULL OR TRIM(%s.descriptifHautPageAutomatique) = ''))",
                                $rootAlias,
                                $rootAlias,
                                $rootAlias,
                                $rootAlias
                            ));
                        } elseif ($value === 'with_manuel') {
                            $qb->andWhere(sprintf("%s.descriptifHautPage IS NOT NULL AND TRIM(%s.descriptifHautPage) != ''", $rootAlias, $rootAlias));
                        } elseif ($value === 'with_auto') {
                            $qb->andWhere(sprintf("%s.descriptifHautPageAutomatique IS NOT NULL AND TRIM(%s.descriptifHautPageAutomatique) != ''", $rootAlias, $rootAlias));
                        } elseif ($value === 'manuel_only') {
                            $qb->andWhere(sprintf("%s.descriptifHautPage IS NOT NULL AND TRIM(%s.descriptifHautPage) != ''", $rootAlias, $rootAlias))
                                ->andWhere(sprintf("(%s.descriptifHautPageAutomatique IS NULL OR TRIM(%s.descriptifHautPageAutomatique) = '')", $rootAlias, $rootAlias));
                        } elseif ($value === 'auto_only') {
                            $qb->andWhere(sprintf("%s.descriptifHautPageAutomatique IS NOT NULL AND TRIM(%s.descriptifHautPageAutomatique) != ''", $rootAlias, $rootAlias))
                                ->andWhere(sprintf("(%s.descriptifHautPage IS NULL OR TRIM(%s.descriptifHautPage) = '')", $rootAlias, $rootAlias));
                        } elseif ($value === 'both') {
                            $qb->andWhere(sprintf("%s.descriptifHautPage IS NOT NULL AND TRIM(%s.descriptifHautPage) != ''", $rootAlias, $rootAlias))
                                ->andWhere(sprintf("%s.descriptifHautPageAutomatique IS NOT NULL AND TRIM(%s.descriptifHautPageAutomatique) != ''", $rootAlias, $rootAlias));
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('formation.typeDiplome')
                    ->label('Type de diplôme')
                    ->entity(
                        class: TypeDiplome::class,
                        label: 'libelle',
                        orderBy: ['libelle' => 'ASC']
                    )
            )
            ->add(
                TextFilter::new('formation.libelle')
                    ->label('Formation')
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        \App\DataTable\Helper\FormationSearchHelper::applyTextFilter($qb, $alias, 'formation', $value, avecTypeDiplome: true);
                    })
            );
    }

    public function configureColumns(): iterable
    {
        return [
            TextColumn::new('id', 'ID')->orderable(true),
            SearchableTemplateColumn::new('libelle', 'Parcours')
                ->field('libelle')
                ->searchField('libelle')
                ->orderable(true)
                ->template('admin/pilotage/descriptifs/column/_parcours.html.twig'),
            SearchableTemplateColumn::new('formation', 'Formation & Composante')
                ->field('formation.sigle')
                ->searchField('formation.sigle')
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => \App\DataTable\Helper\FormationSearchHelper::buildSearchPredicate($qb, $alias, 'formation', $value, $paramName, avecTypeDiplome: true))
                ->template('admin/pilotage/descriptifs/column/_formation.html.twig'),
            SearchableTemplateColumn::new('descriptifHautPageAutomatique', 'Descriptif automatique')
                ->field('descriptifHautPageAutomatique')
                ->searchField('descriptifHautPageAutomatique')
                ->template('admin/pilotage/descriptifs/column/_descriptif_auto.html.twig'),
            SearchableTemplateColumn::new('descriptifHautPage', 'Descriptif manuel')
                ->field('descriptifHautPage')
                ->searchField('descriptifHautPage')
                ->template('admin/pilotage/descriptifs/column/_descriptif_manuel.html.twig'),
        ];
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(
                $this->createEditAction(
                    'app_admin_pilotage_descriptifs_edit',
                    static fn(Parcours $p): array => ['id' => $p->getId()],
                    label: 'Éditer',
                    modal: true,
                    icon: Icon::Pencil
                )
            )
            ->add(
                $this->createShowAction(
                    'parcours_v2_voir',
                    static fn(Parcours $p): array => ['parcours' => $p->getId()],
                    label: 'Voir parcours',
                    modal: false,
                    icon: Icon::Eye
                )->htmlAttributes([
                    'target' => '_blank',
                ])
            )
            ->alignment(ActionsAlignment::Right);
    }

    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        $rootAlias = $qb->getRootAliases()[0];

        $campagneFilter = $request->filters['campagne'] ?? null;
        $campagne = null;
        if ($campagneFilter) {
            $campagne = $this->campagneCollecteRepository->find((int)$campagneFilter);
        }
        if ($campagne === null) {
            $campagne = $this->dataUserSession->getCampagneCollecte();
        }

        $qb->leftJoin(
            sprintf('%s.dpeParcours', $rootAlias),
            'filter_dp',
            Join::WITH,
            'filter_dp.campagneCollecte = :filterCampagne'
        )
            ->leftJoin(sprintf('%s.formation', $rootAlias), 'filter_form')
            ->andWhere('(filter_dp.id IS NOT NULL OR filter_form.dpe = :filterCampagne)')
            ->andWhere('(filter_dp.id IS NULL OR filter_dp.etatReconduction IS NULL OR filter_dp.etatReconduction NOT IN (:etatsFermes))')
            ->andWhere('(filter_form.etatReconduction IS NULL OR filter_form.etatReconduction NOT IN (:etatsFermes))')
            ->setParameter('filterCampagne', $campagne)
            ->setParameter('etatsFermes', TypeModificationDpeEnum::etatsFermes());

        $qb->distinct();

        return $qb;
    }
}
