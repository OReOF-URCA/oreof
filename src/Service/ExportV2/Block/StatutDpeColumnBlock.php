<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Enums\EtatDpeEnum;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;

final readonly class StatutDpeColumnBlock implements ExportV2ColumnBlockInterface
{
    public function getCode(): string
    {
        return 'statut_dpe';
    }

    public function getLabel(): string
    {
        return 'Statut DPE & Validations';
    }

    public function getDescription(): string
    {
        return 'État d\'ouverture, étape workflow, remplissage, dates conseil / CFVU et présence du PV.';
    }

    public function getPriority(): int
    {
        return 10;
    }

    public function getColumns(ExportV2Context $context): array
    {
        return [
            new ExportV2Column('dpe_ouverture', 'État ouverture'),
            new ExportV2Column('dpe_validation', 'État validation'),
            new ExportV2Column('dpe_remplissage', 'Remplissage (%)', align: 'right', type: 'number'),
            new ExportV2Column('dpe_date_conseil', 'Validation composante', align: 'center'),
            new ExportV2Column('dpe_date_cfvu', 'Validation CFVU', align: 'center'),
            new ExportV2Column('dpe_pv', 'Présence PV', align: 'center'),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();
        $parcoursId = $parcours?->getId();
        $formationId = $formation?->getId();

        $etatOuverture = $dpeParcours->getEtatReconduction()?->getLibelle() ?? '';

        $etatKey = array_key_first($dpeParcours->getEtatValidation());
        $etatValidation = $etatKey !== null
            ? (EtatDpeEnum::tryFrom((string)$etatKey)?->libelle() ?? (string)$etatKey)
            : '';

        $remplissage = $parcours !== null ? round($parcours->getRemplissage()->calcul(), 1) : 0;

        $histoMap = $parcoursId !== null ? ($context->historiquesParcours[$parcoursId] ?? []) : [];
        $conseil = $histoMap['conseil'] ?? $histoMap['soumis_conseil'] ?? null;
        $cfvu = $histoMap['cfvu'] ?? $histoMap['soumis_cfvu'] ?? null;

        $hasPv = $formationId !== null && ($context->formationsWithPv[$formationId] ?? false);

        return [
            $etatOuverture,
            $etatValidation,
            $remplissage,
            $conseil?->getDate()?->format('d/m/Y') ?? 'Non validé',
            $cfvu?->getDate()?->format('d/m/Y') ?? 'Non validé',
            $hasPv ? 'Oui' : 'Non',
        ];
    }
}
