<?php

declare(strict_types=1);

namespace App\Workflow\Operation\Handler;

use App\Entity\DpeDemande;
use App\Entity\DpeParcours;
use App\Entity\User;
use App\Enums\EtatDpeEnum;
use App\Enums\TypeModificationDpeEnum;
use Dannebicque\WorkflowOperationsBundle\Contract\OperationHandlerInterface;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Applies the ORéOF domain mutations required when reopening a DPE.
 *
 * The generic executor remains responsible for applying the workflow transition.
 */
final readonly class DpeReopeningOperationHandler implements OperationHandlerInterface
{
    private const SUPPORTED_TRANSITIONS = [
        'reouvrir_sans_cfvu',
        'reouvrir_tacite_sans_cfvu',
        'reouvrir_etablissement',
        'reouvrir_tacite_mccc',
        // 'reouvrir_mccc' est géré par ReouvrirMcccOperationHandler (un seul handler par transition).
    ];

    public function __construct(
        private EntityManagerInterface           $entityManager,
        private \App\Service\VersioningParcours  $versioningParcours,
        private \App\Service\VersioningFormation $versioningFormation,
    )
    {
    }

    public function supports(object $subject, WorkflowOperation $operation): bool
    {
        return $subject instanceof DpeParcours
            && 'dpeParcours' === $operation->workflowName
            && in_array($operation->transitionName, self::SUPPORTED_TRANSITIONS, true);
    }

    public function handle(
        object $subject,
        WorkflowOperation $operation,
        OperationContext $context,
    ): void {
        if (!$subject instanceof DpeParcours) {
            throw new \InvalidArgumentException(sprintf(
                'Expected %s, got %s.',
                DpeParcours::class,
                get_debug_type($subject),
            ));
        }

        if (!$context->actor instanceof User) {
            throw new \DomainException('Un utilisateur ORéOF est requis pour réouvrir le DPE.');
        }

        $parcours = $subject->getParcours();
        $formation = $parcours?->getFormation();
        if (null === $parcours || null === $formation) {
            throw new \DomainException('Le parcours ou sa formation est introuvable.');
        }

        $argumentaire = trim((string) ($context->input['argumentaire'] ?? ''));
        $cleaned = preg_replace('/\s+/', '', $argumentaire);
        if (mb_strlen($cleaned) < 5) {
            throw new \DomainException('Le commentaire doit comporter au moins 5 caractères (hors espaces).');
        }
        $sansCfvu = in_array($operation->transitionName, ['reouvrir_sans_cfvu', 'reouvrir_tacite_sans_cfvu'], true);
        $mcccOnly = in_array($operation->transitionName, ['reouvrir_mccc', 'reouvrir_tacite_mccc'], true);
        $niveauModification = match (true) {
            $sansCfvu => TypeModificationDpeEnum::MODIFICATION_TEXTE,
            $mcccOnly => TypeModificationDpeEnum::MODIFICATION_MCCC,
            default => TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE,
        };

        $demande = new DpeDemande();
        $demande->setFormation($formation);
        $demande->setCampagneCollecte($subject->getCampagneCollecte());
        $demande->setParcours($parcours);
        $demande->setAuteur($context->actor);
        $demande->setEtatDemande(
            $sansCfvu
                ? EtatDpeEnum::en_cours_redaction_ss_cfvu
                : EtatDpeEnum::en_cours_redaction
        );
        $demande->setNiveauDemande('P');
        $demande->setArgumentaireDemande($argumentaire);
        $demande->setNiveauModification($niveauModification);

        $subject->setEtatReconduction($niveauModification);
        $this->entityManager->persist($demande);

        // Sauvegarde de la version de référence pour comparaison ultérieure lors de la clôture
        $this->versioningParcours->saveVersionOfParcours($parcours, new \DateTimeImmutable('now'), true);
        if ($parcours->isParcoursDefaut()) {
            $this->versioningFormation->saveVersionOfFormation($formation, new \DateTimeImmutable('now'), true);
        }
    }
}
