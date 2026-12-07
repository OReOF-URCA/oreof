<?php

declare(strict_types=1);

namespace App\Workflow\Operation\Handler;

use App\Entity\DpeParcours;
use App\Enums\EtatDpeEnum;
use App\Enums\TypeModificationDpeEnum;
use App\Message\GenerateDpeMcccBackup;
use App\Repository\DpeDemandeRepository;
use Dannebicque\WorkflowOperationsBundle\Contract\OperationCompletionHandlerInterface;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class DpeParcoursOperationCompletionHandler implements OperationCompletionHandlerInterface
{
    public function __construct(
        private DpeDemandeRepository $dpeDemandeRepository,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function supports(object $subject, WorkflowOperation $operation): bool
    {
        return $subject instanceof DpeParcours
            && in_array($operation->workflowName, ['dpeParcours', 'dpeParcoursPublication'], true);
    }

    public function complete(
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

        if ('dpeParcoursPublication' === $operation->workflowName) {
            return;
        }

        if ('valider_cfvu' === $operation->transitionName && null !== $subject->getId()) {
            $this->messageBus->dispatch(new GenerateDpeMcccBackup($subject->getId()));
        }

        // Réouverture MCCC ou établissement : si les maquettes étaient publiées/programmées,
        // on rétrograde l'état de publication vers publie_offre (ou non_publie) tout en conservant l'offre publiée.
        if (in_array($operation->transitionName, ['reouvrir_mccc', 'reouvrir_tacite_mccc', 'reouvrir_etablissement'], true)) {
            $pubPlace = $subject->getEtatPublicationPlace();
            if (in_array($pubPlace, ['publie_maquettes', 'a_publier_maquettes'], true)) {
                $subject->setEtatPublication(null !== $subject->getDatePublicationOffre() ? ['publie_offre' => 1] : ['non_publie' => 1]);
                $subject->setDatePublicationMaquettes(null);
            }
        }

        $previousPlace = $context->runtime['previous_place'] ?? null;
        // Réserves du SES : le parcours retourne en rédaction sans CFVU, la réouverture « texte » doit rester active.
        if ('soumis_central_sans_cfvu' === $previousPlace
            && 'en_cours_redaction_ss_cfvu' !== $operation->primaryTargetPlace()) {
            $subject->setEtatReconduction(TypeModificationDpeEnum::OUVERT);
        }

        $parcours = $subject->getParcours();
        if (null === $parcours) {
            return;
        }

        $demande = $this->dpeDemandeRepository->findLastUnclosedDemande($parcours);
        if (null === $demande) {
            return;
        }

        $targetPlace = $operation->primaryTargetPlace();
        if (is_string($targetPlace)) {
            $targetState = EtatDpeEnum::tryFrom($targetPlace);
            if (null !== $targetState) {
                $demande->setEtatDemande($targetState);
            }
        }

        if ('soumis_central' === $previousPlace || in_array($targetPlace, ['valide_cfvu', 'valide_sans_cfvu', 'valide_ses'], true)) {
            $demande->setDateCloture(new \DateTime());
        }
    }
}
