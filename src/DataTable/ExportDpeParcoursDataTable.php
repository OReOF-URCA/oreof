<?php

declare(strict_types=1);

namespace App\DataTable;

use App\Classes\DataUserSession;
use App\Classes\ValidationProcess;
use App\DataTable\Column\SearchableTemplateColumn;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\TypeDiplome;
use App\Enums\EtatDpeEnum;
use App\Repository\ComposanteRepository;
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
final class ExportDpeParcoursDataTable extends AbstractAppDataTable
{
    public function __construct(
        private readonly DataUserSession               $dataUserSession,
        private readonly ValidationProcess             $validationProcess,
        private readonly ComposanteRepository          $composanteRepository,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    )
    {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return parent::configureDataTable($table)
            ->permission('IS_AUTHENTICATED_FULLY')
            ->forwardQueryParameters(['composante'])
            ->pageLength(50)
            ->lengthMenu([[20, 50, 100, -1], ['20', '50', '100', 'Tous']])
            ->order([
                ['name' => 'typeDiplome', 'dir' => 'asc'],
                ['name' => 'formation', 'dir' => 'asc'],
                ['name' => 'parcours', 'dir' => 'asc'],
            ]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $etatValidationOptions = [];
        foreach (array_keys($this->validationProcess->getProcessAll()) as $place) {
            $label = EtatDpeEnum::tryFrom($place)?->libelle() ?? $place;
            $etatValidationOptions[$label] = $place;
        }

        return $filters
            ->add(
                TextFilter::new('formationParcours')
                    ->label('Formation / Parcours')
                    ->query(static function (QueryBuilder $qb, mixed $value): void {
                        if (!is_string($value) || trim($value) === '') {
                            return;
                        }

                        $predicate = self::buildLikePredicate($qb, trim($value), 'filter_exp_formation_parcours', [
                            'exp_type_diplome.libelle',
                            'exp_type_diplome.libelle_court',
                            'exp_mention.libelle',
                            'exp_formation.sigle',
                            'exp_parcours.libelle',
                        ]);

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
                            $qb->andWhere('COALESCE(exp_formation.classique, exp_type_diplome.classique, 1) = :filterClassique')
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
                            $qb->andWhere('IDENTITY(exp_formation.typeDiplome) = :filterTypeDiplome')
                                ->setParameter('filterTypeDiplome', (int)$value);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('etatValidation')
                    ->label('État de validation')
                    ->options($etatValidationOptions)
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if (is_string($value) && $value !== '') {
                            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatValidation, :filterEtatValidation) = 1', $alias))
                                ->setParameter('filterEtatValidation', json_encode([$value => 1]));
                        }
                    })
            );
    }

    /**
     * @param list<string> $expressions
     */
    private static function buildLikePredicate(
        QueryBuilder $qb,
        string       $value,
        string       $paramName,
        array        $expressions,
    ): ?string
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
                ->template('export/datatable/_checkbox.html.twig'),
            SearchableTemplateColumn::new('typeDiplome', 'Type de diplôme')
                ->orderable(true)
                ->orderExpression('exp_type_diplome.libelle')
                ->searchable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildLikePredicate($qb, $value, $paramName, [
                    'exp_type_diplome.libelle',
                    'exp_type_diplome.libelle_court',
                ]))
                ->className('min-w-[10rem]')
                ->template('export/datatable/_type_diplome.html.twig'),
            TemplateColumn::new('typeFormation', 'Type de formation')
                ->orderable(true)
                ->orderExpression('exp_classique_sort')
                ->searchable(false)
                ->className('min-w-[9rem]')
                ->template('publication/datatable/_type_formation.html.twig'),
            SearchableTemplateColumn::new('formation', 'Libellé formation')
                ->orderable(true)
                ->orderExpression('exp_formation_sort')
                ->searchable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildLikePredicate($qb, $value, $paramName, [
                    'exp_mention.libelle',
                    'exp_formation.sigle',
                    'exp_type_diplome.libelle',
                    'exp_type_diplome.libelle_court',
                ]))
                ->className('min-w-[14rem]')
                ->template('export/datatable/_formation.html.twig'),
            SearchableTemplateColumn::new('parcours', 'Libellé parcours')
                ->orderable(true)
                ->orderExpression('exp_parcours.libelle')
                ->searchable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildLikePredicate($qb, $value, $paramName, [
                    'exp_parcours.libelle',
                ]))
                ->className('min-w-[12rem]')
                ->template('export/datatable/_parcours.html.twig'),
            TemplateColumn::new('remplissage', 'Remplissage')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[9rem]')
                ->template('export/datatable/_remplissage.html.twig'),
            TemplateColumn::new('etat', 'État')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[12rem]')
                ->template('export/datatable/_etat.html.twig'),
        ];
    }

    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        $rootAlias = $qb->getRootAliases()[0];

        $qb->innerJoin(sprintf('%s.parcours', $rootAlias), 'exp_parcours')
            ->innerJoin('exp_parcours.formation', 'exp_formation')
            ->leftJoin('exp_formation.mention', 'exp_mention')
            ->leftJoin('exp_formation.typeDiplome', 'exp_type_diplome')
            ->addSelect('COALESCE(exp_formation.classique, exp_type_diplome.classique, 1) AS HIDDEN exp_classique_sort')
            ->addSelect('COALESCE(exp_mention.libelle, exp_formation.sigle) AS HIDDEN exp_formation_sort');

        $campagne = $this->dataUserSession->getCampagneCollecte();
        if ($campagne === null) {
            $qb->andWhere('1 = 0');

            return $qb;
        }

        $qb->andWhere(sprintf('%s.campagneCollecte = :campagne', $rootAlias))
            ->setParameter('campagne', $campagne);

        $httpRequest = $this->getHttpRequest();
        $composanteId = $httpRequest?->query->get('composante');
        $composante = is_scalar($composanteId) && (string)$composanteId !== ''
            ? $this->composanteRepository->find((int)$composanteId)
            : null;

        if (!$composante instanceof Composante || !$this->canAccessComposante($composante)) {
            $qb->andWhere('1 = 0');

            return $qb;
        }

        $qb->andWhere('IDENTITY(exp_formation.composantePorteuse) = :scopeComposanteId')
            ->setParameter('scopeComposanteId', $composante->getId());

        return $qb;
    }

    private function canAccessComposante(Composante $composante): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_ADMIN')
            || $this->authorizationChecker->isGranted('SHOW', [
                'route' => 'app_etablissement',
                'subject' => 'etablissement',
            ])
            || $this->authorizationChecker->isGranted('SHOW', [
                'route' => 'app_composante',
                'subject' => $composante,
            ]);
    }
}
