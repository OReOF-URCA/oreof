<?php
// src/Domain/Mccc/McccCompletionChecker.php
namespace App\Service;

use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\TypeDiplome;
use App\TypeDiplome\TypeDiplomeResolver;

final class McccCompletionChecker
{
    public function __construct(
        private TypeDiplomeResolver $typeDiplomeResolver)
    {
    }

    /**
     * Calcule, pour un owner, la somme des poids par type et retourne true si
     * chaque type présent totalise exactement 100.0.
     *
     * Adapte ici si ta règle métier diffère (ex: seulement certains types requis).
     */
    public function isCompletedForOwner(FicheMatiere|ElementConstitutif $owner): bool
    {
        if ($owner instanceof FicheMatiere && $owner->isHorsDiplome()) {
            return true;
        }
        if ($owner instanceof FicheMatiere) {
            $parcours = $owner->getParcours();
        } elseif ($owner instanceof ElementConstitutif) {
            $parcours = $owner->getParcours();
        } else {
            throw new \InvalidArgumentException('Invalid owner type');
        }

        if ($parcours !== null && $parcours->getFormation()?->getTypeDiplome() !== null) {
            $typeD = $this->typeDiplomeResolver->fromParcours($parcours);

            return $typeD->checkIfMcccValide($owner);
        }

        $typeDiplome = $this->resolveTypeDiplomeFallback($owner);
        if ($typeDiplome === null) {
            return false;
        }

        $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);

        return $typeD->checkIfMcccValide($owner);
    }

    private function resolveTypeDiplomeFallback(FicheMatiere|ElementConstitutif $owner): ?TypeDiplome
    {
        if ($owner instanceof FicheMatiere) {
            if ($owner->getTypeDiplome() !== null) {
                return $owner->getTypeDiplome();
            }

            foreach ($owner->getElementConstitutifs() as $ec) {
                $ecTypeDiplome = $ec->getParcours()?->getFormation()?->getTypeDiplome();
                if ($ecTypeDiplome !== null) {
                    return $ecTypeDiplome;
                }
            }

            return null;
        }

        $ficheMatiere = $owner->getFicheMatiere();
        if ($ficheMatiere !== null) {
            return $ficheMatiere->getTypeDiplome()
                ?? $ficheMatiere->getParcours()?->getFormation()?->getTypeDiplome();
        }

        return null;
    }
}
