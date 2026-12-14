<?php

declare(strict_types=1);

namespace App\DataTable;

use App\Classes\DataUserSession;
use App\Classes\ValidationProcess;
use App\DataTable\Column\SearchableTemplateColumn;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Enums\EtatDpeEnum;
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

#[AsDataTable(DpeParcours::class)]
final class PublicationDpeParcoursDataTable extends AbstractAppDataTable
{
    public function __construct(
        private readonly DataUserSession   $dataUserSession,
        private readonly ValidationProcess $validationProcess,
    )
    {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return parent::configureDataTable($table)
            ->permission('ROLE_ADMIN')
            ->forwardQueryParameters(['typePublication', 'composante', 'value'])
            ->pageLength(20)
            ->order([['name' => 'composante', 'dir' => 'asc']]);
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
                            $qb->andWhere('IDENTITY(pub_formation.composantePorteuse) = :filterComposanteId')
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

                        $qb->andWhere(self::buildFormationParcoursLikePredicate($qb, trim($value), 'filter_formation_parcours'));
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
                            $qb->andWhere('COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) = :filterClassique')
                                ->setParameter('filterClassique', $value === '1' ? 1 : 0);
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('etatValidation')
                    ->label('Validation administrative')
                    ->options($etatValidationOptions)
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if (is_string($value) && $value !== '') {
                            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatValidation, :filterEtatValidation) = 1', $alias))
                                ->setParameter('filterEtatValidation', json_encode([$value => 1]));
                        }
                    })
            )
            ->add(
                ChoiceFilter::new('eligibilitePublication')
                    ->label('Publication & éligibilité')
                    ->options([
                        'Maquettes éligibles' => 'maquettes',
                        'Offre éligible' => 'offre',
                        'Non éligible' => 'non_eligible',
                    ])
                    ->query(static function (QueryBuilder $qb, mixed $value, string $alias): void {
                        if ($value === 'maquettes') {
                            $qb->andWhere(sprintf(
                                '(JSON_CONTAINS(%s.etatValidation, :el_valide_cfvu) = 1 OR (COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) = 0 AND JSON_CONTAINS(%s.etatValidation, :el_valide_ses) = 1))',
                                $alias,
                                $alias,
                            ))
                                ->setParameter('el_valide_cfvu', json_encode(['valide_cfvu' => 1]))
                                ->setParameter('el_valide_ses', json_encode(['valide_ses' => 1]));
                        } elseif ($value === 'offre') {
                            $qb->andWhere(sprintf(
                                '(JSON_CONTAINS(%s.etatValidation, :el_tacite) = 1 OR (COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) = 1 AND JSON_CONTAINS(%s.etatValidation, :el_valide_sans_cfvu) = 1))',
                                $alias,
                                $alias,
                            ))
                                ->setParameter('el_tacite', json_encode(['tacite_reconduction' => 1]))
                                ->setParameter('el_valide_sans_cfvu', json_encode(['valide_sans_cfvu' => 1]));
                        } elseif ($value === 'non_eligible') {
                            $qb->andWhere(sprintf(
                                '(JSON_CONTAINS(%s.etatValidation, :el_valide_cfvu) = 0 AND JSON_CONTAINS(%s.etatValidation, :el_tacite) = 0 AND NOT (COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) = 1 AND JSON_CONTAINS(%s.etatValidation, :el_valide_sans_cfvu) = 1) AND NOT (COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) = 0 AND JSON_CONTAINS(%s.etatValidation, :el_valide_ses) = 1))',
                                $alias,
                                $alias,
                                $alias,
                                $alias,
                            ))
                                ->setParameter('el_valide_cfvu', json_encode(['valide_cfvu' => 1]))
                                ->setParameter('el_tacite', json_encode(['tacite_reconduction' => 1]))
                                ->setParameter('el_valide_sans_cfvu', json_encode(['valide_sans_cfvu' => 1]))
                                ->setParameter('el_valide_ses', json_encode(['valide_ses' => 1]));
                        }
                    })
            );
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
            'pub_type_diplome.libelle',
            'pub_type_diplome.libelle_court',
            'pub_mention.libelle',
            'pub_formation.sigle',
            'pub_parcours.libelle',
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
                ->template('publication/datatable/_checkbox.html.twig'),
            SearchableTemplateColumn::new('composante', 'Composante')
                ->field('formation.composantePorteuse.libelle')
                ->searchField('formation.composantePorteuse.libelle')
                ->orderable(true)
                ->className('min-w-[11rem]')
                ->template('publication/datatable/_composante.html.twig'),
            SearchableTemplateColumn::new('formationParcours', 'Formation / Parcours')
                ->field('formation.mention.libelle')
                ->searchField('parcours.libelle')
                ->orderable(true)
                ->searchPredicate(static fn(QueryBuilder $qb, string $alias, string $value, string $paramName): ?string => self::buildFormationParcoursLikePredicate($qb, $value, $paramName))
                ->className('min-w-[18rem]')
                ->template('publication/datatable/_formation.html.twig'),
            TemplateColumn::new('typeFormation', 'Type de formation')
                ->orderable(true)
                ->orderExpression('pub_classique_sort')
                ->searchable(false)
                ->className('min-w-[9rem]')
                ->template('publication/datatable/_type_formation.html.twig'),
            TemplateColumn::new('etatValidation', 'Validation administrative')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[14rem]')
                ->template('publication/datatable/_suivi.html.twig'),
            TemplateColumn::new('etatPublication', 'Publication & éligibilité')
                ->orderable(false)
                ->searchable(false)
                ->className('min-w-[14rem]')
                ->template('publication/datatable/_publication_status.html.twig'),
            TemplateColumn::new('actions', 'Actions')
                ->orderable(false)
                ->searchable(false)
                ->exportable(false)
                ->className('text-right min-w-[14rem]')
                ->template('publication/datatable/_actions.html.twig'),
        ];
    }

    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        $rootAlias = $qb->getRootAliases()[0];

        $qb->leftJoin(sprintf('%s.formation', $rootAlias), 'pub_formation')
            ->leftJoin('pub_formation.composantePorteuse', 'pub_composante')
            ->leftJoin('pub_formation.mention', 'pub_mention')
            ->leftJoin('pub_formation.typeDiplome', 'pub_type_diplome')
            ->leftJoin(sprintf('%s.parcours', $rootAlias), 'pub_parcours')
            ->addSelect('COALESCE(pub_formation.classique, pub_type_diplome.classique, 1) AS HIDDEN pub_classique_sort');

        $campagne = $this->dataUserSession->getCampagneCollecte();
        if ($campagne !== null) {
            $qb->andWhere(sprintf('%s.campagneCollecte = :campagne', $rootAlias))
                ->setParameter('campagne', $campagne);
        }

        $httpRequest = $this->getHttpRequest();
        $typePublication = $httpRequest?->query->get('typePublication', $httpRequest?->query->get('value'));
        if (is_string($typePublication) && $typePublication !== '') {
            $qb->andWhere(sprintf('JSON_CONTAINS(%s.etatPublication, :etatPub) = 1', $rootAlias))
                ->setParameter('etatPub', json_encode([$typePublication => 1]));
        }

        $idComposante = $httpRequest?->query->get('composante');
        if (is_string($idComposante) && $idComposante !== '' && $idComposante !== 'all') {
            $qb->andWhere('IDENTITY(pub_formation.composantePorteuse) = :scopeComposanteId')
                ->setParameter('scopeComposanteId', (int)$idComposante);
        }

        return $qb;
    }
}
