<?php

namespace App\Security;

use App\Entity\Formation;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Droit de générer la plaquette d'une formation.
 */
class PlaquetteAccess
{
    public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker)
    {
    }

    public function peutVoirFormation(Formation $formation): bool
    {
        if ($this->authorizationChecker->isGranted('SHOW', $formation)) {
            return true;
        }

        // Une composante d'inscription peut aussi diffuser la plaquette.
        foreach ($formation->getComposantesInscription() as $composante) {
            if ($this->authorizationChecker->isGranted('SHOW', $composante)) {
                return true;
            }
        }

        return false;
    }
}
