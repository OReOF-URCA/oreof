<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\ExportV2\ExportV2BaseRowBuilder;

final readonly class TextesCarifColumnBlock implements ExportV2ColumnBlockInterface
{
    public function __construct(
        private ExportV2BaseRowBuilder $baseRowBuilder,
    )
    {
    }

    public function getCode(): string
    {
        return 'textes_carif';
    }

    public function getLabel(): string
    {
        return 'Textes descriptifs & CARIF';
    }

    public function getDescription(): string
    {
        return 'Niveaux entrée / sortie, objectifs, contenu, prérequis, poursuites, débouchés, alternance et rythme.';
    }

    public function getPriority(): int
    {
        return 70;
    }

    public function getColumns(ExportV2Context $context): array
    {
        return [
            new ExportV2Column('carif_niveau_entree', 'Niveau entrée'),
            new ExportV2Column('carif_niveau_sortie', 'Niveau sortie'),
            new ExportV2Column('carif_objectifs', 'Objectifs', wrap: true),
            new ExportV2Column('carif_contenu', 'Contenu de formation', wrap: true),
            new ExportV2Column('carif_prerequis', 'Prérequis', wrap: true),
            new ExportV2Column('carif_poursuites', 'Poursuites d\'études', wrap: true),
            new ExportV2Column('carif_debouches', 'Débouchés', wrap: true),
            new ExportV2Column('carif_alternance', 'Modalités d\'alternance', wrap: true),
            new ExportV2Column('carif_rythme', 'Rythme de formation', wrap: true),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();
        if ($parcours === null || $formation === null) {
            return array_fill(0, 9, '');
        }

        $entreeKey = $formation->getNiveauEntreeValue();
        $entree = $entreeKey !== null
            ? ($context->niveauxLabels[$entreeKey] ?? $formation->getNiveauEntree()?->libelle() ?? $entreeKey)
            : '';

        $sortieKey = $formation->getNiveauSortieValue();
        $sortie = $sortieKey !== null
            ? ($context->niveauxLabels[$sortieKey] ?? $formation->getNiveauSortie()?->libelle() ?? $sortieKey)
            : '';

        $objectifs = $parcours->getObjectifsParcours() ?: $formation->getObjectifsFormation();
        $contenu = $parcours->getContenuFormation() ?: $formation->getContenuFormation();
        $alternance = $parcours->getModalitesAlternance() ?: $formation->getModalitesAlternance();
        $rythme = $parcours->getRythmeFormation()?->getLibelle()
            ?: ($parcours->getRythmeFormationTexte() ?: ($formation->getRythmeFormation()?->getLibelle() ?: $formation->getRythmeFormationTexte()));

        return [
            $entree,
            $sortie,
            $this->baseRowBuilder->cleanText($objectifs),
            $this->baseRowBuilder->cleanText($contenu),
            $this->baseRowBuilder->cleanText($parcours->getPrerequis()),
            $this->baseRowBuilder->cleanText($parcours->getPoursuitesEtudes()),
            $this->baseRowBuilder->cleanText($parcours->getDebouches()),
            $this->baseRowBuilder->cleanText($alternance),
            $this->baseRowBuilder->cleanText($rythme),
        ];
    }
}
