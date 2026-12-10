<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\DTO\Remplissage;
use App\Entity\ChangeRf;
use App\Entity\Formation;
use App\Service\Offre\RemplissageSuspension;
use App\Workflow\Handler\Handlers\ChangeRfOperationHandler;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;

final class ChangeRfOperationHandlerTest extends TestCase
{
    public function testSupportsOnlyChangeRfWorkflow(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $handler = new ChangeRfOperationHandler(new RemplissageSuspension($em));

        self::assertTrue($handler->supports(new ChangeRf(), new WorkflowOperation('changeRf', 'valider_conseil')));
        self::assertFalse($handler->supports(new ChangeRf(), new WorkflowOperation('dpeParcours', 'valider_conseil')));
        self::assertFalse($handler->supports(new Formation(), new WorkflowOperation('changeRf', 'valider_conseil')));
    }

    public function testHandleSuspendsFormationRemplissageBeforeApply(): void
    {
        $formation = new Formation();
        $remplissage = new Remplissage();
        $remplissage->score = 4;
        $remplissage->total = 9;
        $formation->setRemplissage($remplissage);

        $changeRf = (new ChangeRf())->setFormation($formation);

        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getIdentityMap')->willReturn([Formation::class => [$formation]]);
        $uow->method('getScheduledEntityInsertions')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);

        $handler = new ChangeRfOperationHandler(new RemplissageSuspension($em));
        $handler->handle(
            $changeRf,
            new WorkflowOperation('changeRf', 'valider_conseil'),
            OperationContext::empty(),
        );

        $formation->updateRemplissage(new PreFlushEventArgs($em));

        self::assertSame(4, $formation->getRemplissage()->score);
        self::assertSame(9, $formation->getRemplissage()->total);
    }
}
