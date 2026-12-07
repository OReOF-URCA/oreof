<?php

declare(strict_types=1);

namespace App\Email\Vars;

use App\Entity\ChangeRf;

final class ChangeRfVariableProvider implements VariableProviderInterface
{
    public function getNamespace(): string
    {
        return 'changeRf';
    }

    public function provide(array $context): array
    {
        $changeRf = $context['changeRf'] ?? ($context['demande'] ?? null);

        $type = null;
        $ancien = null;
        $nouveau = null;
        $dateDemande = null;
        $datePriseFonction = null;
        $commentaire = null;

        if ($changeRf instanceof ChangeRf) {
            $type = $changeRf->getTypeRf()?->value;
            $ancien = $changeRf->getAncienResponsable()?->getDisplay();
            $nouveau = $changeRf->getNouveauResponsable()?->getDisplay();
            $dateDemande = $changeRf->getDateDemande()?->format('d/m/Y');
            $datePriseFonction = $changeRf->getDatePriseFonction()?->format('d/m/Y');
            $commentaire = $changeRf->getCommentaire();
        } elseif (is_array($changeRf)) {
            $type = is_string($changeRf['type'] ?? null) ? $changeRf['type'] : null;
            $ancien = is_string($changeRf['ancienResponsable'] ?? null) ? $changeRf['ancienResponsable'] : null;
            $nouveau = is_string($changeRf['nouveauResponsable'] ?? null) ? $changeRf['nouveauResponsable'] : null;
            $dateDemande = is_string($changeRf['dateDemande'] ?? null) ? $changeRf['dateDemande'] : null;
            $datePriseFonction = is_string($changeRf['datePriseFonction'] ?? null) ? $changeRf['datePriseFonction'] : null;
            $commentaire = is_string($changeRf['commentaire'] ?? null) ? $changeRf['commentaire'] : null;
        }

        return [
            'type' => $type ?: null,
            'ancienResponsable' => $ancien ?: null,
            'nouveauResponsable' => $nouveau ?: null,
            'dateDemande' => $dateDemande ?: null,
            'datePriseFonction' => $datePriseFonction ?: null,
            'commentaire' => $commentaire ?: null,
        ];
    }

    public function describe(): array
    {
        return [
            'changeRf.type' => 'Type de demande de changement (RF ou Co-RF)',
            'changeRf.ancienResponsable' => 'Nom de l\'ancien responsable (Changement RF)',
            'changeRf.nouveauResponsable' => 'Nom du nouveau responsable (Changement RF)',
            'changeRf.dateDemande' => 'Date de la demande de changement de RF',
            'changeRf.datePriseFonction' => 'Date de prise de fonction souhaitée',
            'changeRf.commentaire' => 'Commentaire de la demande de changement de RF',
        ];
    }

    public function previewDefaults(): array
    {
        return [
            'type' => 'RF',
            'ancienResponsable' => 'Martin Durand',
            'nouveauResponsable' => 'Claire Bernard',
            'dateDemande' => '10/06/2026',
            'datePriseFonction' => '01/09/2026',
            'commentaire' => 'Renouvellement pour la campagne DPE suivante',
        ];
    }
}
