<?php

declare(strict_types=1);

namespace App\DataTable;

use App\Classes\DataUserSession;
use App\DataTable\Column\SearchableTemplateColumn;
use App\Entity\CoherenceAnalyse;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\TypeDiplome;
use App\Enums\EtatPublicationEnum;
use App\Enums\TypeModificationDpeEnum;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TemplateColumn;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Filter\ChoiceFilter;
use Pentiminax\UX\DataTables\Filter\TextFilter;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Filters;
use Pentiminax\UX\DataTables\Query\LikeValueEscaper;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AsDataTable(DpeParcours::class)]
final class ValidationDpeParcoursDataTable extends AbstractAppDataTable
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
            ->order([['name' => 'composante', 'dir' => 'asc']]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $filters->add(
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
                        $qb->andWhere('IDENTITY(val_formation.composantePorteuse) = :filterComposanteId')
                            ->setParameter('filterComposanteId', (int)$value);
                    }
                })
        );

        $publicationOptions = [];
        foreach (EtatPublicationEnum::cases() as $enum) {
            $publicationOptions[$enum->libelle()] = $enum->value;
        }

        $reconductionOptions = [];
        foreach (TypeModificationDpeEnum::cases() as $enum) {
            $reconductionOptions[$enum->getLibelle()] = $enum->value;
        }

        $filters
            ->add(
                TextFilter::new('formationParcours')
                    ->label('Formation / Parcours')
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if (!is_string($value) || trim($value) === '') {
                            return;
                        }

                        $predicate = self::buildFormationParcoursLikePredicate($qb, trim($value), 'filter_val_formation_parcours');
                        if ($predicate !== null) {
                            $qb->andWhere($predicate);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('classique')
                    ->label('Type de formation')
                    ->options([
                        'Diplômes nationaux (classiques)' => '1',
                        'Formations d’établissement (non classiques)' => '0',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value === '1' || $value === '0') {
                            $qb->andWhere('COALESCE(val_formation.classique, val_type_diplome.classique, 1) = :filterClassique')
                                ->setParameter('filterClassique', $value === '1' ? 1 : 0);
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
                            $qb->andWhere('IDENTITY(val_formation.typeDiplome) = :filterTypeDiplome')
                                ->setParameter('filterTypeDiplome', (int)$value);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('etatPublication')
                    ->label('Suivi : publication')
                    ->options($publicationOptions)
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if (is_string($value) && $value !== '') {
                            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatPublication, :filterEtatPublication) = 1', $alias))
                                ->setParameter('filterEtatPublication', json_encode([$value => 1]));
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('etatReconduction')
                    ->label('Suivi : type de demande')
                    ->options($reconductionOptions)
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if (is_string($value) && $value !== '') {
                            $qb->andWhere(sprintf('%s.etatReconduction = :filterEtatReconduction', $alias))
                                ->setParameter('filterEtatReconduction', $value);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('bcc')
                    ->label('BCC')
                    ->options([
                        'Complet' => '1',
                        'Incomplet' => '0',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        self::applyStepFilter($qb, 3, $value);
                    })
            )
            ->add(
                ChoiceFilter::new('mccc')
                    ->label('MCCC')
                    ->options([
                        'Complet' => '1',
                        'Incomplet' => '0',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        self::applyStepFilter($qb, 4, $value);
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
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if ($value === '100') {
                            $qb->andWhere("JSON_EXTRACT(val_parcours.remplissage, '$.total') > 0 AND JSON_EXTRACT(val_parcours.remplissage, '$.score') >= JSON_EXTRACT(val_parcours.remplissage, '$.total')");
                        } elseif ($value === 'partiel') {
                            $qb->andWhere("JSON_EXTRACT(val_parcours.remplissage, '$.total') > 0 AND JSON_EXTRACT(val_parcours.remplissage, '$.score') > 0 AND JSON_EXTRACT(val_parcours.remplissage, '$.score') < JSON_EXTRACT(val_parcours.remplissage, '$.total')");
                        } elseif ($value === '0') {
                            $qb->andWhere("(val_parcours.remplissage IS NULL OR JSON_EXTRACT(val_parcours.remplissage, '$.total') IS NULL OR JSON_EXTRACT(val_parcours.remplissage, '$.total') = 0 OR JSON_EXTRACT(val_parcours.remplissage, '$.score') = 0)");
                        } elseif ($value === 'incomplet') {
                            $qb->andWhere("(val_parcours.remplissage IS NULL OR JSON_EXTRACT(val_parcours.remplissage, '$.total') IS NULL OR JSON_EXTRACT(val_parcours.remplissage, '$.total') = 0 OR JSON_EXTRACT(val_parcours.remplissage, '$.score') < JSON_EXTRACT(val_parcours.remplissage, '$.total'))");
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
                            $qb->andWhere('val_coherence.status IN (:valIssueStatuses)')
                                ->setParameter('valIssueStatuses', [
                                    CoherenceAnalyse::STATUS_ALERT,
                                    CoherenceAnalyse::STATUS_WARNING,
                                ]);
                        } elseif (in_array($value, [
                            CoherenceAnalyse::STATUS_ALERT,
                            CoherenceAnalyse::STATUS_WARNING,
                            CoherenceAnalyse::STATUS_OK,
                        ], true)) {
                            $qb->andWhere('val_coherence.status = :valCoherenceStatus')
                                ->setParameter('valCoherenceStatus', $value);
                        } elseif ($value === 'not_analyzed') {
                            $qb->andWhere('val_coherence.id IS NULL');
                        } elseif ($value === 'ai_only') {
                            $qb->andWhere('val_coherence.id IS NOT NULL AND val_coherence.isAiGenerated = true');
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
            'val_type_diplome.libelle',
            'val_type_diplome.libelle_court',
            'val_mention.libelle',
            'val_formation.sigle',
            'val_parcours.libelle',
        ];

        return '(' . implode(' OR ', array_map(
                static fn(string $expr): string => sprintf("LOWER(COALESCE(%s, '')) LIKE :%s ESCAPE '%s'", $expr, $paramName, $escape),
                $expressions,
            )) . ')';
    }

    private static function applyStepFilter(QueryBuilder $qb, int $step, mixed $value): void
    {
        $path = sprintf("$.\"%d\"", $step);

        if ($value === '1') {
            $qb->andWhere(sprintf("JSON_CONTAINS(val_parcours.etatSteps, 'true', '%s') = 1", $path));
        } elseif ($value === '0') {
            $qb->andWhere(sprintf("(val_parcours.etatSteps IS NULL OR JSON_EXTRACT(val_parcours.etatSteps, '%s') IS NULL OR JSON_CONTAINS(val_parcours.etatSteps, 'true', '%s') = 0)", $path, $path));
        }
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
                ->template('validation/datatable/_checkbox.html.twig'),
            SearchableTemplateColumn::new('composante', 'Composante')
                ->field('formation.composantePorteuse.libelle')
                ->searchField('formation.composantePorteuse.libelle')
                ->orderable(true)
                ->className('min-w-[12rem]')
                ->template('validation/datatable/_composante.html.twig'),
            SearchableTemplateColumn::new('formationParcours', 'Formation / Parcours')
                ->field('formation.mention.libelle')
                ->searchField('parcours.libelle')
                ->orderable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildFormationParcoursLikePredicate($qb, $value, $paramName))
                ->className('min-w-[20rem]')
                ->template('validation/datatable/_formation_compact.html.twig'),
            TemplateColumn::new('etatValidation', 'Suivi')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[15rem]')
                ->template('validation/datatable/_suivi_compact.html.twig'),
            TemplateColumn::new('bcc', 'BCC')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[8rem]')
                ->template('validation/datatable/_bcc.html.twig'),
            TemplateColumn::new('mccc', 'MCCC')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[8rem]')
                ->template('validation/datatable/_maquette.html.twig'),
            TemplateColumn::new('remplissage', 'Remplissage')
                ->orderable(true)
                ->orderExpression('val_remplissage_pct')
                ->searchable(false)
                ->template('validation/datatable/_remplissage.html.twig'),
            TemplateColumn::new('coherence', 'Cohérence')
                ->permission('ROLE_ADMIN')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[9rem]')
                ->template('validation/datatable/_coherence.html.twig'),
            TemplateColumn::new('actions', 'Actions')
                ->orderable(false)
                ->searchable(false)
                ->exportable(false)
                ->className('text-right min-w-[11rem]')
                ->template('validation/datatable/_actions.html.twig'),
        ];
    }

    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        $rootAlias = $qb->getRootAliases()[0];

        $qb->leftJoin(sprintf('%s.formation', $rootAlias), 'val_formation')
            ->leftJoin('val_formation.composantePorteuse', 'val_composante')
            ->leftJoin('val_formation.mention', 'val_mention')
            ->leftJoin('val_formation.typeDiplome', 'val_type_diplome')
            ->leftJoin(sprintf('%s.parcours', $rootAlias), 'val_parcours')
            ->leftJoin('val_parcours.coherenceAnalyse', 'val_coherence')
            ->addSelect("CASE WHEN JSON_EXTRACT(val_parcours.remplissage, '$.total') > 0 THEN (JSON_EXTRACT(val_parcours.remplissage, '$.score') * 100.0 / JSON_EXTRACT(val_parcours.remplissage, '$.total')) ELSE 0 END AS HIDDEN val_remplissage_pct");

        $campagne = $this->dataUserSession->getCampagneCollecte();
        if ($campagne !== null) {
            $qb->andWhere(sprintf('%s.campagneCollecte = :campagne', $rootAlias))
                ->setParameter('campagne', $campagne);
        }

        $httpRequest = $this->getHttpRequest();
        $typeValidation = $httpRequest?->query->get('typeValidation', $httpRequest?->query->get('value'));
        if (is_string($typeValidation) && $typeValidation !== '') {
            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatValidation, :etatDpe) = 1', $rootAlias))
                ->setParameter('etatDpe', json_encode([$typeValidation => 1]));
        }

        $idComposante = $httpRequest?->query->get('composante');
        if (is_string($idComposante) && $idComposante !== '' && $idComposante !== 'all') {
            $qb->andWhere('IDENTITY(val_formation.composantePorteuse) = :scopeComposanteId')
                ->setParameter('scopeComposanteId', (int)$idComposante);
        }

        return $qb;
    }
}
