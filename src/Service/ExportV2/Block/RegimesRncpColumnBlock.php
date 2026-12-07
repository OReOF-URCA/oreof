<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

final readonly class RegimesRncpColumnBlock implements ExportV2ColumnBlockInterface
{
    public function getCode(): string
    {
        return 'regimes_rncp';
    }

    public function getLabel(): string
    {
        return 'Régimes d\'inscription & RNCP';
    }

    public function getDescription(): string
    {
        return 'Code RNCP, indicateur alternance et colonnes dynamiques par régime d\'inscription.';
    }

    public function getPriority(): int
    {
        return 30;
    }

    public function getColumns(ExportV2Context $context): array
    {
        $columns = [
            new ExportV2Column('rncp_code', 'RNCP', align: 'center'),
            new ExportV2Column('regimes_alternance', 'Alternance', align: 'center'),
        ];

        foreach ($context->regimesLabels as $key => $label) {
            $columns[] = new ExportV2Column('regime_' . $key, $label, align: 'center');
        }

        return $columns;
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();

        $rncp = $parcours?->getCodeRNCP();
        if ($rncp === null || trim($rncp) === '') {
            $rncp = $formation?->getCodeRNCP() ?? '';
        }

        $values = [
            $rncp,
            $parcours?->isAlternance() ? 'Oui' : 'Non',
        ];

        $parcoursRegimes = $parcours?->getRegimeInscriptionValues() ?? [];
        foreach (array_keys($context->regimesLabels) as $key) {
            $values[] = in_array((string)$key, $parcoursRegimes, true) ? 'X' : '';
        }

        return $values;
    }
}
