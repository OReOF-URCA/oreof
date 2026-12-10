<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use LogicException;
use ReflectionClass;
use Throwable;

final class DeleteExceptionFormatter
{
    public static function format(string $targetLabel, Throwable $exception): string
    {
        if ($exception instanceof LogicException) {
            return $exception->getMessage();
        }

        $fkException = self::findException($exception, ForeignKeyConstraintViolationException::class);
        if ($fkException !== null) {
            $message = $fkException->getMessage();
            if (preg_match('/`([^`]+)`\.`([^`]+)`, CONSTRAINT `([^`]+)` FOREIGN KEY \(`([^`]+)`\) REFERENCES `([^`]+)`/', $message, $matches) === 1) {
                return sprintf(
                    'Impossible de supprimer « %s » : une dépendance en base de données bloque la suppression (table « %s », colonne « %s » référençant « %s », contrainte %s).',
                    $targetLabel,
                    $matches[2],
                    $matches[4],
                    $matches[5],
                    $matches[3]
                );
            }

            return sprintf(
                'Impossible de supprimer « %s » : une contrainte d\'intégrité référentielle en base de données bloque la suppression (%s).',
                $targetLabel,
                $fkException->getMessage()
            );
        }

        $shortClass = (new ReflectionClass($exception))->getShortName();

        return sprintf(
            'Erreur lors de la suppression de « %s » (%s) : %s',
            $targetLabel,
            $shortClass,
            $exception->getMessage()
        );
    }

    /**
     * @template T of Throwable
     * @param class-string<T> $className
     * @return T|null
     */
    private static function findException(Throwable $exception, string $className): ?Throwable
    {
        $current = $exception;
        while ($current !== null) {
            if ($current instanceof $className) {
                return $current;
            }
            $current = $current->getPrevious();
        }

        return null;
    }
}
