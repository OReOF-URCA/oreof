<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Entity\DpeParcours;
use App\Workflow\Operation\Handler\DpePublicationOperationHandler;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DpePublicationOperationHandlerTest extends TestCase
{
    private DpePublicationOperationHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new DpePublicationOperationHandler();
    }

    public function testSupportsOnlyDpeParcoursPublicationWorkflow(): void
    {
        $dpe = new DpeParcours();

        self::assertTrue($this->handler->supports($dpe, new WorkflowOperation('dpeParcoursPublication', 'publier_offre')));
        self::assertFalse($this->handler->supports($dpe, new WorkflowOperation('dpeParcours', 'valider_cfvu')));
        self::assertFalse($this->handler->supports(new \stdClass(), new WorkflowOperation('dpeParcoursPublication', 'publier_offre')));
    }

    public function testProgrammerPublicationOffreRequiresAndStoresDate(): void
    {
        $dpe = new DpeParcours();
        $op = new WorkflowOperation('dpeParcoursPublication', 'programmer_publication_offre');

        $this->handler->handle($dpe, $op, new OperationContext(input: ['date' => '2026-07-10']));
        self::assertSame('2026-07-10', $dpe->getDatePublicationOffre()?->format('Y-m-d'));

        $immutable = new DateTimeImmutable('2026-08-15');
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'programmer_republication_offre'),
            new OperationContext(input: ['datePublication' => $immutable])
        );
        self::assertSame('2026-08-15', $dpe->getDatePublicationOffre()?->format('Y-m-d'));

        $this->expectException(\DomainException::class);
        $this->handler->handle($dpe, $op, OperationContext::empty());
    }

    public function testPublierAndRepublierOffreDateBehavior(): void
    {
        $dpe = new DpeParcours();
        $publier = new WorkflowOperation('dpeParcoursPublication', 'publier_offre');

        // First publication initializes datePublicationOffre
        $this->handler->handle($dpe, $publier, OperationContext::empty());
        self::assertNotNull($dpe->getDatePublicationOffre());

        // Preserves existing date when publishing
        $scheduled = new DateTime('2026-06-01');
        $dpe->setDatePublicationOffre($scheduled);
        $this->handler->handle($dpe, $publier, OperationContext::empty());
        self::assertSame('2026-06-01', $dpe->getDatePublicationOffre()?->format('Y-m-d'));

        // Republication refreshes datePublicationOffre
        $republier = new WorkflowOperation('dpeParcoursPublication', 'republier_offre');
        $this->handler->handle($dpe, $republier, OperationContext::empty());
        self::assertNotSame('2026-06-01', $dpe->getDatePublicationOffre()?->format('Y-m-d'));
    }

    public function testMaquettesAndCancelAndDepublier(): void
    {
        $dpe = new DpeParcours();

        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'programmer_publication_maquettes'),
            new OperationContext(input: ['date' => new DateTime('2026-09-01')])
        );
        self::assertSame('2026-09-01', $dpe->getDatePublicationMaquettes()?->format('Y-m-d'));

        // publier_maquettes fills missing datePublicationOffre while preserving existing datePublicationMaquettes
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'publier_maquettes'),
            OperationContext::empty()
        );
        self::assertNotNull($dpe->getDatePublicationOffre());
        self::assertSame('2026-09-01', $dpe->getDatePublicationMaquettes()?->format('Y-m-d'));

        // annuler_publication_maquettes clears only maquettes date
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'annuler_publication_maquettes'),
            OperationContext::empty()
        );
        self::assertNull($dpe->getDatePublicationMaquettes());
        self::assertNotNull($dpe->getDatePublicationOffre());

        // annuler_publication_offre clears offer date
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'annuler_publication_offre'),
            OperationContext::empty()
        );
        self::assertNull($dpe->getDatePublicationOffre());

        // depublier clears both dates
        $dpe->setDatePublicationOffre(new DateTime('2026-05-01'));
        $dpe->setDatePublicationMaquettes(new DateTime('2026-09-01'));
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'depublier'),
            OperationContext::empty()
        );
        self::assertNull($dpe->getDatePublicationOffre());
        self::assertNull($dpe->getDatePublicationMaquettes());
    }

    public function testProgrammerMaquettesWithoutDateThrows(): void
    {
        $dpe = new DpeParcours();

        $this->expectException(\DomainException::class);
        $this->handler->handle(
            $dpe,
            new WorkflowOperation('dpeParcoursPublication', 'programmer_publication_maquettes'),
            OperationContext::empty()
        );
    }
}
