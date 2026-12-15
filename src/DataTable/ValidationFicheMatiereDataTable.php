<?php

declare(strict_types=1);

namespace App\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\Column\SearchableTemplateColumn;
use App\Entity\CoherenceAnalyse;
use App\Entity\Composante;
use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\TypeDiplome;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TemplateColumn;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Filter\ChoiceFilter;
use Pentiminax\UX\DataTables\Filter\TernaryFilter;
use Pentiminax\UX\DataTables\Filter\TextFilter;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Filters;
use Pentiminax\UX\DataTables\Query\LikeValueEscaper;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AsDataTable(FicheMatiere::class)]
final class ValidationFicheMatiereDataTable extends AbstractAppDataTable
{
    public function __construct(
        private readonly DataUserSession               $dataUserSession,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    )
    {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return parent::configureDataTable($table)
            ->permission('IS_AUTHENTICATED_FULLY')
            ->forwardQueryParameters(['typeValidation', 'composante', 'value'])
            ->pageLength(20)
            ->order([['name' => 'libelle', 'dir' => 'asc']]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $filters
            ->add(
                TextFilter::new('libelle')
                    ->label('Fiche matière')
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if (!is_string($value) || trim($value) === '') {
                            return;
                        }

                        $term = sprintf('%%%s%%', LikeValueEscaper::escape(mb_strtolower(trim($value))));
                        $qb->setParameter('filter_val_fm_libelle', $term);
                        $escape = LikeValueEscaper::ESCAPE_CHARACTER;

                        $qb->andWhere(sprintf(
                            "(LOWER(COALESCE(%s.libelle, '')) LIKE :filter_val_fm_libelle ESCAPE '%s' OR LOWER(COALESCE(%s.sigle, '')) LIKE :filter_val_fm_libelle ESCAPE '%s' OR LOWER(COALESCE(%s.codeApogee, '')) LIKE :filter_val_fm_libelle ESCAPE '%s')",
                            $alias,
                            $escape,
                            $alias,
                            $escape,
                            $alias,
                            $escape,
                        ));
                    })
            )
            ->add(
                ChoiceFilter::new('composante')
                    ->label('Composante')
                    ->entity(
                        class: Composante::class,
                        label: 'libelle',
                        queryBuilder: static function (EntityRepository $repo, QueryBuilder $qb): void {
                            $qb->where('e.inscriptionUniquement = 0')
                                ->orWhere('e.inscriptionUniquement IS NULL')
                                ->orderBy('e.libelle', 'ASC');
                        }
                    )
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value !== null && $value !== '') {
                            $qb->andWhere('IDENTITY(val_fm_formation.composantePorteuse) = :filterComposanteId')
                                ->setParameter('filterComposanteId', (int)$value);
                        }
                    })
            )
            ->add(
                TextFilter::new('formationParcours')
                    ->label('Formation / Parcours')
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if (!is_string($value) || trim($value) === '') {
                            return;
                        }

                        $predicate = self::buildFormationParcoursLikePredicate($qb, trim($value), 'filter_val_fm_formation_parcours');
                        if ($predicate !== null) {
                            $qb->andWhere($predicate);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('typeDiplome')
                    ->label('Type de diplôme')
                    ->entity(
                        class: TypeDiplome::class,
                        label: 'libelle',
                        orderBy: ['libelle' => 'ASC']
                    )
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value !== null && $value !== '') {
                            $qb->andWhere('IDENTITY(val_fm_formation.typeDiplome) = :filterTypeDiplome')
                                ->setParameter('filterTypeDiplome', (int)$value);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('responsableFicheMatiere')
                    ->label('Référent')
                    ->entity(
                        class: User::class,
                        label: 'display',
                        orderBy: ['nom' => 'ASC', 'prenom' => 'ASC']
                    )
            )
            ->add(
                TernaryFilter::new('utilise')
                    ->label('Utilisé ?')
                    ->trueLabel('Oui')
                    ->falseLabel('Non')
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        $rootAlias = $qb->getRootAliases()[0];
                        if ($value === '1' || $value === true || $value === 'true') {
                            $qb->andWhere(sprintf('(SELECT COUNT(ec.id) FROM %s ec WHERE ec.ficheMatiere = %s) > 0', ElementConstitutif::class, $rootAlias));
                        } elseif ($value === '0' || $value === false || $value === 'false') {
                            $qb->andWhere(sprintf('(SELECT COUNT(ec.id) FROM %s ec WHERE ec.ficheMatiere = %s) = 0', ElementConstitutif::class, $rootAlias));
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('remplissage')
                    ->label('Remplissage')
                    ->options([
                        'Complet (100 %)' => '100',
                        'Partiel (1 - 99 %)' => 'partiel',
                        'Vide (0 %)' => '0',
                        'Incomplet (< 100 %)' => 'incomplet',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if ($value === '100') {
                            $qb->andWhere(sprintf("JSON_EXTRACT(%s.remplissage, '$.total') > 0 AND JSON_EXTRACT(%s.remplissage, '$.score') >= JSON_EXTRACT(%s.remplissage, '$.total')", $alias, $alias, $alias));
                        } elseif ($value === 'partiel') {
                            $qb->andWhere(sprintf("JSON_EXTRACT(%s.remplissage, '$.total') > 0 AND JSON_EXTRACT(%s.remplissage, '$.score') > 0 AND JSON_EXTRACT(%s.remplissage, '$.score') < JSON_EXTRACT(%s.remplissage, '$.total')", $alias, $alias, $alias, $alias));
                        } elseif ($value === '0') {
                            $qb->andWhere(sprintf("(%s.remplissage IS NULL OR JSON_EXTRACT(%s.remplissage, '$.total') IS NULL OR JSON_EXTRACT(%s.remplissage, '$.total') = 0 OR JSON_EXTRACT(%s.remplissage, '$.score') = 0)", $alias, $alias, $alias, $alias));
                        } elseif ($value === 'incomplet') {
                            $qb->andWhere(sprintf("(%s.remplissage IS NULL OR JSON_EXTRACT(%s.remplissage, '$.total') IS NULL OR JSON_EXTRACT(%s.remplissage, '$.total') = 0 OR JSON_EXTRACT(%s.remplissage, '$.score') < JSON_EXTRACT(%s.remplissage, '$.total'))", $alias, $alias, $alias, $alias, $alias));
                        }
                    })
            );

        if ($this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            $filters->add(
                ChoiceFilter::new('coherenceStatus')
                    ->label('Cohérence')
                    ->options([
                        'Anomalies (Alertes + À vérifier)' => 'all_issues',
                        'Alertes critiques uniquement' => CoherenceAnalyse::STATUS_ALERT,
                        'À vérifier uniquement' => CoherenceAnalyse::STATUS_WARNING,
                        'Cohérent' => CoherenceAnalyse::STATUS_OK,
                        'Non analysé' => 'not_analyzed',
                        'Analysé par IA' => 'ai_only',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value === 'all_issues') {
                            $qb->andWhere('val_fm_coherence.status IN (:valFmIssueStatuses)')
                                ->setParameter('valFmIssueStatuses', [
                                    CoherenceAnalyse::STATUS_ALERT,
                                    CoherenceAnalyse::STATUS_WARNING,
                                ]);
                        } elseif (in_array($value, [
                            CoherenceAnalyse::STATUS_ALERT,
                            CoherenceAnalyse::STATUS_WARNING,
                            CoherenceAnalyse::STATUS_OK,
                        ], true)) {
                            $qb->andWhere('val_fm_coherence.status = :valFmCoherenceStatus')
                                ->setParameter('valFmCoherenceStatus', $value);
                        } elseif ($value === 'not_analyzed') {
                            $qb->andWhere('val_fm_coherence.id IS NULL');
                        } elseif ($value === 'ai_only') {
                            $qb->andWhere('val_fm_coherence.id IS NOT NULL AND val_fm_coherence.isAiGenerated = true');
                        }
                    })
            );
        }

        return $filters;
    }

    private static function buildFormationParcoursLikePredicate(QueryBuilder $qb, string $value, string $paramName): ?string
    {
        $term = trim($value);
        if ($term === '') {
            return null;
        }

        $qb->setParameter(
            $paramName,
            sprintf('%%%s%%', LikeValueEscaper::escape(mb_strtolower($term))),
        );

        $escape = LikeValueEscaper::ESCAPE_CHARACTER;
        $expressions = [
            'val_fm_type_diplome.libelle',
            'val_fm_type_diplome.libelle_court',
            'val_fm_mention.libelle',
            'val_fm_formation.sigle',
            'val_fm_parcours.libelle',
        ];

        return '(' . implode(' OR ', array_map(
                static fn(string $expr): string => sprintf("LOWER(COALESCE(%s, '')) LIKE :%s ESCAPE '%s'", $expr, $paramName, $escape),
                $expressions,
            )) . ')';
    }

    public function configureColumns(): iterable
    {
        return [
            TemplateColumn::new('select', 'Sélection')
                ->title('')
                ->width('2.5rem')
                ->orderable(false)
                ->searchable(false)
                ->exportable(false)
                ->className('text-center align-middle')
                ->template('validation/datatable/_fiche_checkbox.html.twig'),
            SearchableTemplateColumn::new('libelle', 'Fiche matière')
                ->field('libelle')
                ->searchField('libelle')
                ->orderable(true)
                ->searchable(true)
                ->className('min-w-[16rem]')
                ->template('structure/fiche_matiere/_column_libelle.html.twig'),
            SearchableTemplateColumn::new('composante', 'Composante')
                ->field('parcours.formation.composantePorteuse.libelle')
                ->searchField('parcours.formation.composantePorteuse.libelle')
                ->orderable(true)
                ->className('min-w-[11rem]')
                ->template('validation/datatable/_fiche_composante.html.twig'),
            SearchableTemplateColumn::new('formationParcours', 'Mention / Parcours')
                ->field('parcours.formation.mention.libelle')
                ->searchField('parcours.libelle')
                ->orderable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildFormationParcoursLikePredicate($qb, $value, $paramName))
                ->className('min-w-[18rem]')
                ->template('validation/datatable/_fiche_formation.html.twig'),
            TemplateColumn::new('etatFiche', 'État')
                ->orderable(false)
                ->searchable(false)
                ->template('structure/fiche_matiere/_column_etat.html.twig'),
            TemplateColumn::new('remplissage', 'Remplissage')
                ->orderable(true)
                ->orderExpression('val_fm_remplissage_pct')
                ->searchable(false)
                ->template('structure/fiche_matiere/_column_remplissage.html.twig'),
            TemplateColumn::new('coherence', 'Cohérence')
                ->permission('ROLE_ADMIN')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[9rem]')
                ->template('validation/datatable/_fiche_coherence.html.twig'),
            TemplateColumn::new('actions', 'Actions')
                ->orderable(false)
                ->searchable(false)
                ->exportable(false)
                ->className('text-right min-w-[8rem]')
                ->template('validation/datatable/_fiche_actions.html.twig'),
        ];
    }

    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        $rootAlias = $qb->getRootAliases()[0];

        $qb->leftJoin(sprintf('%s.parcours', $rootAlias), 'val_fm_parcours')
            ->leftJoin('val_fm_parcours.formation', 'val_fm_formation')
            ->leftJoin('val_fm_formation.composantePorteuse', 'val_fm_composante')
            ->leftJoin('val_fm_formation.mention', 'val_fm_mention')
            ->leftJoin('val_fm_formation.typeDiplome', 'val_fm_type_diplome')
            ->leftJoin(sprintf('%s.coherenceAnalyse', $rootAlias), 'val_fm_coherence')
            ->addSelect(sprintf(
                "CASE WHEN JSON_EXTRACT(%s.remplissage, '$.total') > 0 THEN (JSON_EXTRACT(%s.remplissage, '$.score') * 100.0 / JSON_EXTRACT(%s.remplissage, '$.total')) ELSE 0 END AS HIDDEN val_fm_remplissage_pct",
                $rootAlias,
                $rootAlias,
                $rootAlias,
            ));

        $campagne = $this->dataUserSession->getCampagneCollecte();
        if ($campagne !== null) {
            $qb->andWhere(sprintf('%s.campagneCollecte = :campagne', $rootAlias))
                ->setParameter('campagne', $campagne);
        }

        $httpRequest = $this->getHttpRequest();
        $typeValidation = $httpRequest?->query->get('typeValidation', $httpRequest?->query->get('value'));
        if (is_string($typeValidation) && $typeValidation !== '') {
            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatFiche, :etatFiche) = 1', $rootAlias))
                ->setParameter('etatFiche', json_encode([$typeValidation => 1]));
        }

        $idComposante = $httpRequest?->query->get('composante');
        if (is_string($idComposante) && $idComposante !== '' && $idComposante !== 'all') {
            $qb->andWhere('IDENTITY(val_fm_formation.composantePorteuse) = :scopeComposanteId')
                ->setParameter('scopeComposanteId', (int)$idComposante);
        }

        return $qb;
    }
}
