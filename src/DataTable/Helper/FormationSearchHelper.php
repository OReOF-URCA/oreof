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
    ): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        $predicate = self::buildSearchPredicate($qb, $alias, $formationPath, $value, $paramName);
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
    ): ?string
    {
        $term = trim($value);
        if ($term === '') {
            return null;
        }

        $mentionExpr = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.mention.libelle');
        $mentionTexteExpr = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.mentionTexte');
        $sigleExpr = RelationFieldResolver::resolve($qb, $alias, $formationPath . '.sigle');

        $qb->setParameter(
            $paramName,
            sprintf('%%%s%%', LikeValueEscaper::escape(mb_strtolower($term))),
        );

        $escape = LikeValueEscaper::ESCAPE_CHARACTER;

        return sprintf(
            "(LOWER(%s) LIKE :%s ESCAPE '%s' OR LOWER(%s) LIKE :%s ESCAPE '%s' OR LOWER(%s) LIKE :%s ESCAPE '%s')",
            $mentionExpr,
            $paramName,
            $escape,
            $mentionTexteExpr,
            $paramName,
            $escape,
            $sigleExpr,
            $paramName,
            $escape,
        );
    }
}
