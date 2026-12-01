<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

final readonly class ResponsablesColumnBlock implements ExportV2ColumnBlockInterface
{
    public function getCode(): string
    {
        return 'responsables';
    }

    public function getLabel(): string
    {
        return 'Responsables & Coordonnées';
    }

    public function getDescription(): string
    {
        return 'Responsables et co-responsables de mention et de parcours (nom, email, login).';
    }

    public function getPriority(): int
    {
        return 20;
    }

    public function getColumns(ExportV2Context $context): array
    {
        return [
            new ExportV2Column('resp_mention_nom', 'Resp. mention'),
            new ExportV2Column('resp_mention_email', 'Resp. mention email'),
            new ExportV2Column('resp_mention_login', 'Resp. mention login'),
            new ExportV2Column('co_resp_mention_nom', 'Co-resp. mention'),
            new ExportV2Column('co_resp_mention_email', 'Co-resp. mention email'),
            new ExportV2Column('co_resp_mention_login', 'Co-resp. mention login'),
            new ExportV2Column('resp_parcours_nom', 'Resp. parcours'),
            new ExportV2Column('resp_parcours_email', 'Resp. parcours email'),
            new ExportV2Column('resp_parcours_login', 'Resp. parcours login'),
            new ExportV2Column('co_resp_parcours_nom', 'Co-resp. parcours'),
            new ExportV2Column('co_resp_parcours_email', 'Co-resp. parcours email'),
            new ExportV2Column('co_resp_parcours_login', 'Co-resp. parcours login'),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();

        $rm = $formation?->getResponsableMention();
        $crm = $formation?->getCoResponsable();
        $rp = $parcours?->getRespParcours();
        $crp = $parcours?->getCoResponsable();

        return [
            $rm?->getDisplay() ?? '',
            $rm?->getEmail() ?? '',
            $rm?->getUsername() ?? '',
            $crm?->getDisplay() ?? '',
            $crm?->getEmail() ?? '',
            $crm?->getUsername() ?? '',
            $rp?->getDisplay() ?? '',
            $rp?->getEmail() ?? '',
            $rp?->getUsername() ?? '',
            $crp?->getDisplay() ?? '',
            $crp?->getEmail() ?? '',
            $crp?->getUsername() ?? '',
        ];
    }
}
