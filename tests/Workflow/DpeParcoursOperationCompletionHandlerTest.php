<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\DpeParcours;
use App\Message\GenerateDpeMcccBackup;
use App\Repository\DpeDemandeRepository;
use App\Workflow\Operation\Handler\DpeParcoursOperationCompletionHandler;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class DpeParcoursOperationCompletionHandlerTest extends TestCase
{
    public function testCfvuValidationQueuesTheMcccBackup(): void
    {
        $subject = new DpeParcours();
        $id = new \ReflectionProperty($subject, 'id');
        $id->setValue($subject, 42);

        $dispatched = [];
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(static function (object $message, array $stamps = []) use (&$dispatched): Envelope {
                $dispatched[] = $message;

                return Envelope::wrap($message, $stamps);
            });

        $handler = new DpeParcoursOperationCompletionHandler(
            $this->createMock(DpeDemandeRepository::class),
            $messageBus,
        );

        $handler->complete(
            $subject,
            new WorkflowOperation('dpeParcours', 'valider_cfvu'),
            OperationContext::empty(),
        );

        self::assertCount(1, $dispatched);
        self::assertInstanceOf(GenerateDpeMcccBackup::class, $dispatched[0]);
        self::assertSame(42, $dispatched[0]->dpeParcoursId);
    }

    public function testAnotherTransitionDoesNotQueueTheMcccBackup(): void
    {
        $subject = new DpeParcours();
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $handler = new DpeParcoursOperationCompletionHandler(
            $this->createMock(DpeDemandeRepository::class),
            $messageBus,
        );

        $handler->complete(
            $subject,
            new WorkflowOperation('dpeParcours', 'valider_central'),
            OperationContext::empty(),
        );
    }

    public function testReopeningDowngradesPublicationMaquettesToPublieOffreWhenOffreDateExists(): void
    {
        $offerDate = new \DateTime('2026-06-15');
        $maquetteDate = new \DateTime('2026-09-01');

        foreach (['reouvrir_mccc', 'reouvrir_tacite_mccc', 'reouvrir_etablissement'] as $transition) {
            $subject = new DpeParcours();
            $subject->setEtatPublication(['publie_maquettes' => 1]);
            $subject->setDatePublicationOffre($offerDate);
            $subject->setDatePublicationMaquettes($maquetteDate);

            $messageBus = $this->createMock(MessageBusInterface::class);
            $messageBus->expects(self::never())->method('dispatch');

            $handler = new DpeParcoursOperationCompletionHandler(
                $this->createMock(DpeDemandeRepository::class),
                $messageBus,
            );

            $handler->complete(
                $subject,
                new WorkflowOperation('dpeParcours', $transition),
                OperationContext::empty(),
            );

            self::assertSame(['publie_offre' => 1], $subject->getEtatPublication(), $transition);
            self::assertSame($offerDate, $subject->getDatePublicationOffre(), $transition);
            self::assertNull($subject->getDatePublicationMaquettes(), $transition);
        }
    }

    public function testReopeningDowngradesScheduledMaquettesToNonPublieWithoutOffreDate(): void
    {
        $subject = new DpeParcours();
        $subject->setEtatPublication(['a_publier_maquettes' => 1]);
        $subject->setDatePublicationOffre(null);
        $subject->setDatePublicationMaquettes(new \DateTime('2026-09-01'));

        $messageBus = $this->createMock(MessageBusInterface::class);
        $handler = new DpeParcoursOperationCompletionHandler(
            $this->createMock(DpeDemandeRepository::class),
            $messageBus,
        );

        $handler->complete(
            $subject,
            new WorkflowOperation('dpeParcours', 'reouvrir_mccc'),
            OperationContext::empty(),
        );

        self::assertSame(['non_publie' => 1], $subject->getEtatPublication());
        self::assertNull($subject->getDatePublicationMaquettes());
    }

    public function testReopeningPreservesPublieOffreState(): void
    {
        $offerDate = new \DateTime('2026-06-15');
        $subject = new DpeParcours();
        $subject->setEtatPublication(['publie_offre' => 1]);
        $subject->setDatePublicationOffre($offerDate);

        $messageBus = $this->createMock(MessageBusInterface::class);
        $handler = new DpeParcoursOperationCompletionHandler(
            $this->createMock(DpeDemandeRepository::class),
            $messageBus,
        );

        $handler->complete(
            $subject,
            new WorkflowOperation('dpeParcours', 'reouvrir_mccc'),
            OperationContext::empty(),
        );

        self::assertSame(['publie_offre' => 1], $subject->getEtatPublication());
        self::assertSame($offerDate, $subject->getDatePublicationOffre());
    }

    public function testPublicationWorkflowCompletionIsNoOp(): void
    {
        $subject = new DpeParcours();
        $demandeRepo = $this->createMock(DpeDemandeRepository::class);
        $demandeRepo->expects(self::never())->method('findLastUnclosedDemande');
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $handler = new DpeParcoursOperationCompletionHandler($demandeRepo, $messageBus);
        self::assertTrue($handler->supports($subject, new WorkflowOperation('dpeParcoursPublication', 'publier_offre')));

        $handler->complete(
            $subject,
            new WorkflowOperation('dpeParcoursPublication', 'publier_offre'),
            OperationContext::empty(),
        );
    }
}
