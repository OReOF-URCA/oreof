<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

final readonly class IdentifiantsColumnBlock implements ExportV2ColumnBlockInterface
{
    public function getCode(): string
    {
        return 'identifiants';
    }

    public function getLabel(): string
    {
        return 'Identifiants & Codes techniques';
    }

    public function getDescription(): string
    {
        return 'Identifiants internes, sigles, code Apogée parcours et version DPE.';
    }

    public function getPriority(): int
    {
        return 80;
    }

    public function getColumns(ExportV2Context $context): array
    {
        return [
            new ExportV2Column('id_formation', 'ID Formation', align: 'right', type: 'number'),
            new ExportV2Column('sigle_formation', 'Sigle Formation'),
            new ExportV2Column('id_parcours', 'ID Parcours', align: 'right', type: 'number'),
            new ExportV2Column('sigle_parcours', 'Sigle Parcours'),
            new ExportV2Column('code_apogee_parcours', 'Code Apogée Parcours', align: 'center'),
            new ExportV2Column('version_dpe', 'Version DPE', align: 'center'),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();

        return [
            $formation?->getId() ?? '',
            $formation?->getSigle() ?? '',
            $parcours?->getId() ?? '',
            $parcours?->getSigle() ?? '',
            $parcours?->getCodeApogee() ?? '',
            $dpeParcours->getVersion() ?? '',
        ];
    }
}
