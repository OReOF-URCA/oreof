<?php

declare(strict_types=1);

namespace App\Workflow\Operation\Handler;

use App\Entity\DpeParcours;
use Dannebicque\WorkflowOperationsBundle\Contract\OperationHandlerInterface;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;

/**
 * Handles date bookkeeping on dpeParcoursPublication transitions.
 */
final readonly class DpePublicationOperationHandler implements OperationHandlerInterface
{
    public function supports(object $subject, WorkflowOperation $operation): bool
    {
        return $subject instanceof DpeParcours && 'dpeParcoursPublication' === $operation->workflowName;
    }

    public function handle(
        object            $subject,
        WorkflowOperation $operation,
        OperationContext  $context,
    ): void
    {
        if (!$subject instanceof DpeParcours) {
            throw new \InvalidArgumentException(sprintf('Expected %s, got %s.', DpeParcours::class, get_debug_type($subject)));
        }

        $dateInput = $this->resolveDateInput($context);

        match ($operation->transitionName) {
            'programmer_publication_offre', 'programmer_republication_offre' => $this->handleProgramOffer($subject, $dateInput),
            'publier_offre', 'republier_offre' => $this->handlePublishOffer($subject, $operation->transitionName),
            'annuler_publication_offre' => $subject->setDatePublicationOffre(null),
            'programmer_publication_maquettes' => $this->handleProgramMaquettes($subject, $dateInput),
            'publier_maquettes' => $this->handlePublishMaquettes($subject),
            'annuler_publication_maquettes', 'annuler_publication_maquettes_non_publie' => $subject->setDatePublicationMaquettes(null),
            'depublier' => $this->handleDepublier($subject),
            default => null,
        };
    }

    private function handleProgramOffer(DpeParcours $subject, ?\DateTime $date): void
    {
        if (null === $date) {
            throw new \DomainException('La date de publication de l’offre est obligatoire.');
        }

        $subject->setDatePublicationOffre($date);
    }

    private function handlePublishOffer(DpeParcours $subject, string $transitionName): void
    {
        if ('republier_offre' === $transitionName || null === $subject->getDatePublicationOffre()) {
            $subject->setDatePublicationOffre(new \DateTime());
        }
    }

    private function handleProgramMaquettes(DpeParcours $subject, ?\DateTime $date): void
    {
        if (null === $date) {
            throw new \DomainException('La date de publication des maquettes est obligatoire.');
        }

        $subject->setDatePublicationMaquettes($date);
    }

    private function handlePublishMaquettes(DpeParcours $subject): void
    {
        if (null === $subject->getDatePublicationOffre()) {
            $subject->setDatePublicationOffre(new \DateTime());
        }

        if (null === $subject->getDatePublicationMaquettes()) {
            $subject->setDatePublicationMaquettes(new \DateTime());
        }
    }

    private function handleDepublier(DpeParcours $subject): void
    {
        $subject->setDatePublicationOffre(null);
        $subject->setDatePublicationMaquettes(null);
    }

    private function resolveDateInput(OperationContext $context): ?\DateTime
    {
        $raw = $context->input['date'] ?? $context->input['datePublication'] ?? null;

        if ($raw instanceof \DateTime) {
            return $raw;
        }

        if ($raw instanceof \DateTimeInterface) {
            return \DateTime::createFromInterface($raw);
        }

        if (is_string($raw) && '' !== trim($raw)) {
            try {
                return new \DateTime($raw);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
