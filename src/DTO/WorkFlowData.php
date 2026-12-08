<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/DTO/WorkFlowData.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 04/10/2025 06:31
 */

namespace App\DTO;

use App\Entity\ChangeRf;
use App\Entity\Composante;
use App\Entity\DpeFormation;
use App\Entity\DpeParcours;
use App\Entity\Etablissement;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;

class WorkFlowData
{
    public ?Composante $composante = null;
    public ?DpeParcours $dpeParcours = null;
    public ?Parcours $parcours = null;
    public ?Formation $formation = null;
    public ?FicheMatiere $fiche = null;
    public ?ChangeRf $changeRf = null;
    public ?DpeFormation $dpeFormation = null;
    public ?bool $hasParcours = false;

    public function __construct(object $data)
    {
        switch (get_class($data)) {
            case Composante::class:
                $this->composante = $data;
                break;
            case DpeParcours::class:
                $this->dpeParcours = $data;
                $this->parcours = $data->getParcours();
                $this->formation = $this->parcours?->getFormation() ?? $data->getFormation();
                $this->hasParcours = $this->parcours?->isParcoursDefaut() === false;
                $this->composante = $this->formation?->getComposantePorteuse();
                break;
            case Parcours::class:
                $this->parcours = $data;
                $this->formation = $data->getFormation();
                $this->hasParcours = $this->parcours->isParcoursDefaut() === false;
                $this->composante = $this->formation?->getComposantePorteuse();
                $this->dpeParcours = $this->parcours->getDpeParcours()->first() ?: null;
                break;
            case Formation::class:
                $this->formation = $data;
                $this->composante = $this->formation->getComposantePorteuse();
                $this->dpeParcours = $this->formation->getDpeParcours()->first() ?: null;
                $this->parcours = $this->dpeParcours?->getParcours();
                $this->hasParcours = $this->parcours?->isParcoursDefaut() === false;
                break;
            case FicheMatiere::class:
                $this->fiche = $data;
                $this->parcours = $this->fiche->getParcours();
                $this->formation = $this->parcours?->getFormation();
                $this->hasParcours = $this->parcours?->isParcoursDefaut() === false;
                $this->composante = $this->formation?->getComposantePorteuse();
                $this->dpeParcours = $this->parcours?->getDpeParcours()->first() ?: null;
                break;
            case ChangeRf::class:
                $this->changeRf = $data;
                $this->formation = $data->getFormation();
                $this->composante = $this->formation?->getComposantePorteuse();
                break;
            case DpeFormation::class:
                $this->dpeFormation = $data;
                $this->formation = $data->getFormation();
                $this->composante = $this->formation?->getComposantePorteuse();
                break;
            default:
                break;
        }
    }

    public function toArray(): array
    {
        return [
            'composante' => $this->composante,
            'dpeParcours' => $this->dpeParcours,
            'parcours' => $this->parcours,
            'formation' => $this->formation,
            'fiche' => $this->fiche,
            'demande' => $this->changeRf,
            'changeRf' => $this->changeRf,
            'dpeFormation' => $this->dpeFormation,
            'hasParcours' => $this->hasParcours,
        ];
    }

    public function getTitre(array $meta): ?string
    {
        $formationDisplay = $this->formation?->getDisplay() ?? '';
        $parcoursLibelle = $this->parcours?->getLibelle() ?? '';

        if ($this->hasParcours) {
            if (array_key_exists('titre_with_parcours', $meta) && $meta['titre_with_parcours'] !== '') {
                return sprintf($meta['titre_with_parcours'], $parcoursLibelle, $formationDisplay);
            }
        }

        if (array_key_exists('titre', $meta) && $meta['titre'] !== '') {
            return sprintf($meta['titre'], $formationDisplay);
        }

        return '';
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->composante?->getEtablissement();
    }

    public function getEmailCentral(): ?string
    {
        return $this->getEtablissement()?->getEmailCentral();
    }

    public function getEmailOreof(): ?string
    {
        return $this->getEtablissement()?->getEmailOreof();
    }
}
