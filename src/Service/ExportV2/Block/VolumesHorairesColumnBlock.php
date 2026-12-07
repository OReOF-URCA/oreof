<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Block;

use App\Entity\DpeParcours;
use App\Entity\Parcours;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\VolumeHoraireParcoursCalculator;

final readonly class VolumesHorairesColumnBlock implements ExportV2ColumnBlockInterface
{
    public function __construct(
        private VolumeHoraireParcoursCalculator $volumeHoraireParcoursCalculator,
    )
    {
    }

    public function getCode(): string
    {
        return 'volumes_horaires';
    }

    public function getLabel(): string
    {
        return 'Volumes horaires (N / N-1)';
    }

    public function getDescription(): string
    {
        return 'Heures étudiant, heures EqTD majorées, comparaison N-1 et écarts.';
    }

    public function getPriority(): int
    {
        return 60;
    }

    public function getColumns(ExportV2Context $context): array
    {
        $prevLabel = $context->getCampagnePrecedenteLabel();
        $currLabel = $context->getCampagneCouranteLabel();

        return [
            new ExportV2Column('vh_parcours_n1', 'Parcours ' . $prevLabel),
            new ExportV2Column('vh_etu_n1', 'Heures Etu. ' . $prevLabel, align: 'right', type: 'number'),
            new ExportV2Column('vh_etu_n', 'Heures Etu. ' . $currLabel, align: 'right', type: 'number'),
            new ExportV2Column('vh_ecart_etu', 'Écart Etu.', align: 'right', type: 'number'),
            new ExportV2Column('vh_eqtd_n1', 'Heures EqTD maj. ' . $prevLabel, align: 'right', type: 'number'),
            new ExportV2Column('vh_eqtd_n', 'Heures EqTD maj. ' . $currLabel, align: 'right', type: 'number'),
            new ExportV2Column('vh_ecart_eqtd', 'Écart EqTD maj.', align: 'right', type: 'number'),
            new ExportV2Column('vh_commentaire', 'Commentaire volume', wrap: true),
        ];
    }

    public function extractValues(DpeParcours $dpeParcours, ExportV2Context $context): array
    {
        $parcours = $dpeParcours->getParcours();
        if (!$parcours instanceof Parcours) {
            return array_fill(0, 8, '');
        }

        $origine = $parcours->getParcoursOrigineCopie();
        $parcoursN1Label = match (true) {
            $origine === null => 'Pas de parcours N-1',
            $origine->isParcoursDefaut() => 'Sans parcours',
            default => $origine->getDisplay(),
        };

        $previousRef = $origine ?? $parcours;
        $previousRefId = $previousRef->getId();
        $previousVolume = $previousRefId !== null ? ($context->volumesPrecedents[$previousRefId] ?? null) : null;

        $heuresPrecedentes = $previousVolume?->getHeuresTotal();
        $heuresPrecedentesMaj = $previousVolume?->getHeuresTotalMajore();

        $commentaire = $dpeParcours->isNonOuvert() ? 'Parcours non ouvert' : '';
        $heuresCourantes = '';
        $heuresCourantesMaj = '';
        $ecart = '';
        $ecartMaj = '';

        try {
            $parcoursId = $parcours->getId();
            $currentVolume = ($parcoursId !== null && isset($context->volumesCourants[$parcoursId]))
                ? $context->volumesCourants[$parcoursId]
                : $this->volumeHoraireParcoursCalculator->calculate($parcours, $context->campagneCollecte);

            $total = $currentVolume->getHeuresTotal();
            $totalMaj = $currentVolume->getHeuresTotalMajore();

            $heuresCourantes = $this->formatHeures($total);
            $heuresCourantesMaj = $this->formatHeures($totalMaj);

            if ($heuresPrecedentes !== null) {
                $ecart = $this->formatHeures($total - $heuresPrecedentes);
            }
            if ($heuresPrecedentesMaj !== null) {
                $ecartMaj = $this->formatHeures($totalMaj - $heuresPrecedentesMaj);
            }
        } catch (\Throwable $e) {
            $commentaire = trim($commentaire . ' Erreur calcul volume : ' . $e->getMessage());
        }

        return [
            $parcoursN1Label,
            $heuresPrecedentes !== null ? $this->formatHeures($heuresPrecedentes) : '',
            $heuresCourantes,
            $ecart,
            $heuresPrecedentesMaj !== null ? $this->formatHeures($heuresPrecedentesMaj) : '',
            $heuresCourantesMaj,
            $ecartMaj,
            $commentaire,
        ];
    }

    private function formatHeures(float $heures): float|int
    {
        $rounded = round($heures, 2);

        return (float)(int)$rounded === $rounded ? (int)$rounded : $rounded;
    }
}
