<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\ExportV2\ExportV2BaseRowBuilder;

final readonly class SeipColumnBlock implements ExportV2ColumnBlockInterface
{
    public function __construct(
        private ExportV2BaseRowBuilder $baseRowBuilder,
    )
    {
    }

    public function getCode(): string
    {
        return 'seip';
    }

    public function getLabel(): string
    {
        return 'SEIP (Stage, Projet, TER, Modalités)';
    }

    public function getDescription(): string
    {
        return 'Modalités d\'enseignement, stages, projets tutorés, mémoires / TER et situations professionnelles.';
    }

    public function getPriority(): int
    {
        return 40;
    }

    public function getColumns(ExportV2Context $context): array
    {
        return [
            new ExportV2Column('seip_modalites', 'Modalités enseignement'),
            new ExportV2Column('seip_stage', 'Stage', align: 'center'),
            new ExportV2Column('seip_stage_heures', 'Heures stage', align: 'right', type: 'number'),
            new ExportV2Column('seip_stage_texte', 'Modalités stage', wrap: true),
            new ExportV2Column('seip_projet', 'Projet', align: 'center'),
            new ExportV2Column('seip_projet_heures', 'Heures projet', align: 'right', type: 'number'),
            new ExportV2Column('seip_projet_texte', 'Modalités projet', wrap: true),
            new ExportV2Column('seip_memoire', 'TER / Mémoire', align: 'center'),
            new ExportV2Column('seip_memoire_texte', 'Modalités TER / Mémoire', wrap: true),
            new ExportV2Column('seip_situation_pro', 'Situation pro.', align: 'center'),
            new ExportV2Column('seip_situation_pro_heures', 'Heures sit. pro.', align: 'right', type: 'number'),
            new ExportV2Column('seip_situation_pro_texte', 'Modalités sit. pro.', wrap: true),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        if ($parcours === null) {
            return array_fill(0, 12, '');
        }

        $modaliteKey = $parcours->getModalitesEnseignementValue();
        $modaliteLabel = $modaliteKey !== null
            ? ($context->modalitesLabels[$modaliteKey] ?? $parcours->getModalitesEnseignement()?->libelle() ?? $modaliteKey)
            : '';

        return [
            $modaliteLabel,
            $parcours->isHasStage() ? 'Oui' : 'Non',
            $parcours->getNbHeuresStages() ?? '',
            $this->baseRowBuilder->cleanText($parcours->getStageText()),
            $parcours->isHasProjet() ? 'Oui' : 'Non',
            $parcours->getNbHeuresProjet() ?? '',
            $this->baseRowBuilder->cleanText($parcours->getProjetText()),
            $parcours->isHasMemoire() ? 'Oui' : 'Non',
            $this->baseRowBuilder->cleanText($parcours->getMemoireText()),
            $parcours->isHasSituationPro() ? 'Oui' : 'Non',
            $parcours->getNbHeuresSituationPro() ?? '',
            $this->baseRowBuilder->cleanText($parcours->getSituationProText()),
        ];
    }
}
