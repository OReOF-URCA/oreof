<?php

namespace App\Security\Voter;

use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\User;
use App\Enums\CentreGestionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

final class ParcoursAccessVoter extends Voter
{
    public const RELATED_TO_PARCOURS = 'RELATED_TO_PARCOURS';

    public const ROLE_SAISIE_FORM_GENERIQUE_DIRECTION = 'ROLE_SAISIE_FORM_GENERIQUE_DIRECTION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (in_array($attribute, [self::RELATED_TO_PARCOURS])
            && ($subject instanceof Parcours || $subject instanceof Formation)
        ) || ($attribute === self::ROLE_SAISIE_FORM_GENERIQUE_DIRECTION);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        // Si c'est un administrateur, on autorise directement
        if(in_array('ROLE_ADMIN', $user->getRoles(), true)){
            return true;
        }

        switch ($attribute) {
            case self::RELATED_TO_PARCOURS:
                return $this->isUserLinkedToParcours($subject, $user->getId());
                break;
            case self::ROLE_SAISIE_FORM_GENERIQUE_DIRECTION:
                return $this->canUseGenericForm($user);
                break;
        }

        return false;
    }

    private function isUserLinkedToParcours(mixed $subject, ?int $userId): bool {
        if ($userId === null) {
            return false;
        }
        $responsablesId = [];
        if ($subject instanceof Parcours){
            $responsablesId[] = $subject->getRespParcours()?->getId() ?? null;
            $responsablesId[] = $subject->getCoResponsable()?->getId() ?? null;
            $responsablesId[] = $subject->getFormation()?->getResponsableMention()?->getId() ?? null;
            $responsablesId[] = $subject->getFormation()?->getCoResponsable()?->getId() ?? null;
            $responsablesId[] = $subject->getFormation()?->getComposantePorteuse()?->getResponsableDpe()?->getId() ?? null;
        }
        elseif ($subject instanceof Formation) {
            $responsablesId[] = $subject->getResponsableMention()?->getId() ?? null;
            $responsablesId[] = $subject->getCoResponsable()?->getId() ?? null;
            $responsablesId[] = $subject->getComposantePorteuse()?->getResponsableDpe()?->getId() ?? null;
            foreach($subject->getParcours() as $p) {
                $responsablesId[] = $p->getRespParcours()?->getId() ?? null;
                $responsablesId[] = $p->getCoResponsable()?->getId() ?? null;
            }
        }

        return in_array($userId, $responsablesId, true);
    }

    private function canUseGenericForm(User $user): bool
    {
        foreach ($user->getUserProfils() as $p) {
            $profil = $p->getProfil();
            if (
                $profil?->getCode() === self::ROLE_SAISIE_FORM_GENERIQUE_DIRECTION
                && $profil->getCentre() === CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT
            ) {
                return true;
            }
        }

        return false;
    }
}
