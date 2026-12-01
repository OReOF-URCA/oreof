<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

use App\Entity\CampagneCollecte;
use App\Entity\HistoriqueParcours;
use App\Entity\VolumeHoraireParcours;

final class ExportV2Context
{
    /**
     * @param array<int, array<string, HistoriqueParcours>> $historiquesParcours
     * @param array<int, bool> $formationsWithPv
     * @param array<int, VolumeHoraireParcours> $volumesCourants
     * @param array<int, VolumeHoraireParcours> $volumesPrecedents
     * @param array<string, string> $regimesLabels
     * @param array<string, string> $modalitesLabels
     * @param array<string, string> $niveauxLabels
     */
    public function __construct(
        public readonly CampagneCollecte  $campagneCollecte,
        public readonly ?CampagneCollecte $campagnePrecedente = null,
        public readonly array             $historiquesParcours = [],
        public readonly array             $formationsWithPv = [],
        public readonly array             $volumesCourants = [],
        public readonly array             $volumesPrecedents = [],
        public readonly array             $regimesLabels = [],
        public readonly array             $modalitesLabels = [],
        public readonly array             $niveauxLabels = [],
    )
    {
    }

    public function getCampagneCouranteLabel(): string
    {
        return $this->campagneCollecte->getAnneeUniversitaire()?->getLibelle()
            ?? $this->campagneCollecte->getLibelle()
            ?? sprintf('%d/%d', $this->campagneCollecte->getAnnee() - 1, $this->campagneCollecte->getAnnee());
    }

    public function getCampagnePrecedenteLabel(): string
    {
        if ($this->campagnePrecedente instanceof CampagneCollecte) {
            return $this->campagnePrecedente->getAnneeUniversitaire()?->getLibelle()
                ?? $this->campagnePrecedente->getLibelle()
                ?? sprintf('%d/%d', $this->campagnePrecedente->getAnnee() - 1, $this->campagnePrecedente->getAnnee());
        }

        return 'N-1';
    }
}
