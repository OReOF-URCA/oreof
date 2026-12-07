<?php

declare(strict_types=1);

namespace App\DataTable\Helper;

use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Query\LikeValueEscaper;
use Pentiminax\UX\DataTables\Query\RelationFieldResolver;

/**
 * Helper DQL pour la recherche textuelle sur Formation (qui n'a pas de colonne `libelle` mappée ;
 * son affichage provient de mention.libelle, mentionTexte et sigle).
 */
final class FormationSearchHelper
{
    public static function applyTextFilter(
        QueryBuilder $qb,
        string       $alias,
        string       $formationPath,
        mixed        $value,
        string       $paramName = 'filter_formation_libelle',
        bool         $avecTypeDiplome = false,
    ): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        $predicate = self::buildSearchPredicate($qb, $alias, $formationPath, $value, $paramName, $avecTypeDiplome);
        if ($predicate !== null) {
            $qb->andWhere($predicate);
        }
    }

    public static function buildSearchPredicate(
        QueryBuilder $qb,
        string       $alias,
        string       $formationPath,
        string       $value,
        string       $paramName,
        bool         $avecTypeDiplome = false,
    ): ?string
    {
        $term = trim($value);
        if ($term === '') {
            return null;
        }

        $mentionExpr = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.mention.libelle');
        $mentionTexteExpr = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.mentionTexte');
        $expressions = [
            $mentionExpr,
            $mentionTexteExpr,
            RelationFieldResolver::resolve($qb, $alias, $formationPath . '.sigle'),
        ];
        if ($avecTypeDiplome) {
            $expressions[] = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.typeDiplome.libelle');
        }

        $qb->setParameter(
            $paramName,
            sprintf('%%%s%%', LikeValueEscaper::escape(mb_strtolower($term))),
        );

        $escape = LikeValueEscaper::ESCAPE_CHARACTER;

        return '(' . implode(' OR ', array_map(
            static fn(string $expression): string => sprintf("LOWER(%s) LIKE :%s ESCAPE '%s'", $expression, $paramName, $escape),
            $expressions,
        )) . ')';
    }
}
