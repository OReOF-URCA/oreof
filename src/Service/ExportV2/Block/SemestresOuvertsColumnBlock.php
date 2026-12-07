<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

final readonly class SemestresOuvertsColumnBlock implements ExportV2ColumnBlockInterface
{
    public function getCode(): string
    {
        return 'semestres_ouverts';
    }

    public function getLabel(): string
    {
        return 'Semestres ouverts / fermés';
    }

    public function getDescription(): string
    {
        return 'Statut d\'ouverture des semestres 1 à 6 du parcours.';
    }

    public function getPriority(): int
    {
        return 50;
    }

    public function getColumns(ExportV2Context $context): array
    {
        $columns = [];
        for ($i = 1; $i <= 6; $i++) {
            $columns[] = new ExportV2Column('semestre_' . $i, 'Semestre ' . $i, align: 'center');
        }

        return $columns;
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        if ($parcours === null) {
            return array_fill(0, 6, '');
        }

        $semestresByOrdre = [];
        foreach ($parcours->getSemestreParcours() as $semestreParcours) {
            $ordre = $semestreParcours->getOrdre();
            if ($ordre !== null && $ordre >= 1 && $ordre <= 6) {
                $semestresByOrdre[$ordre] = ($semestreParcours->getSemestre()?->isNonDispense() || !$semestreParcours->isOuvert())
                    ? 'Fermé'
                    : 'Ouvert';
            }
        }

        $values = [];
        for ($i = 1; $i <= 6; $i++) {
            $values[] = $semestresByOrdre[$i] ?? '';
        }

        return $values;
    }
}
