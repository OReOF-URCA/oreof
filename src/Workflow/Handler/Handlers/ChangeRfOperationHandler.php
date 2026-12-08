<?php

declare(strict_types=1);

namespace App\Workflow\Handler\Handlers;

use App\Entity\ChangeRf;
use App\Service\Offre\RemplissageSuspension;
use Dannebicque\WorkflowOperationsBundle\Contract\OperationHandlerInterface;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;

/**
 * Suspend le recalcul du remplissage avant l'application de la transition ChangeRf :
 * le subscriber de notification flushe l'EntityManager pendant workflow->apply(),
 * avant même l'exécution du CompletionHandler.
 */
final readonly class ChangeRfOperationHandler implements OperationHandlerInterface
{
    public function __construct(private RemplissageSuspension $remplissageSuspension)
    {
    }

    public function supports(object $subject, WorkflowOperation $operation): bool
    {
        return $subject instanceof ChangeRf && 'changeRf' === $operation->workflowName;
    }

    public function handle(
        object            $subject,
        WorkflowOperation $operation,
        OperationContext  $context,
    ): void
    {
        if (!$subject instanceof ChangeRf) {
            throw new \InvalidArgumentException(sprintf('Expected %s, got %s.', ChangeRf::class, get_debug_type($subject)));
        }

        $subject->getFormation()?->suspendreRecalculRemplissage();
        $this->remplissageSuspension->suspendre();
    }
}
