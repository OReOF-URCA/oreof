<?php

declare(strict_types=1);

namespace App\Tests\Unit\Doctrine;

use App\Doctrine\McccEntityListener;
use App\Entity\FicheMatiere;
use App\Entity\Mccc;
use App\Entity\TypeDiplome;
use App\Service\McccCompletionChecker;
use App\TypeDiplome\TypeDiplomeHandlerInterface;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

final class McccEntityListenerTest extends TestCase
{
    public function testPreRemoveAndPostRemoveSkipOwnersScheduledForDelete(): void
    {
        $listener = $this->createListener(true);

        $fiche = new FicheMatiere();
        $mccc = new Mccc();
        $mccc->setFicheMatiere($fiche);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('isScheduledForDelete')->willReturnCallback(
            static fn(object $obj): bool => $obj === $fiche
        );

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('contains')->willReturnCallback(
            static fn(object $obj): bool => $obj === $fiche
        );

        $listener->preRemove($mccc, new PreRemoveEventArgs($mccc, $em));
        $this->assertSame([], $listener->getOwnersToFlush());

        $listener->postRemove($mccc, new PostRemoveEventArgs($mccc, $em));
        $this->assertSame([], $listener->getOwnersToFlush());
    }

    private function createListener(bool $mcccValide): McccEntityListener
    {
        $handler = $this->createMock(TypeDiplomeHandlerInterface::class);
        $handler->method('checkIfMcccValide')->willReturn($mcccValide);

        $container = new class($handler) implements ContainerInterface {
            public function __construct(private TypeDiplomeHandlerInterface $handler)
            {
            }

            public function get(string $id): mixed
            {
                return $this->handler;
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        $checker = new McccCompletionChecker(new TypeDiplomeResolver($container));

        return new McccEntityListener($checker);
    }

    public function testPostFlushUpdatesManagedAliveOwnersViaDbalWithoutNestedFlush(): void
    {
        $listener = $this->createListener(true);

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelleCourt('BUT');

        $ficheAlive = new FicheMatiere();
        $ficheAlive->setTypeDiplome($typeDiplome);
        $this->setEntityId($ficheAlive, 42);

        $ficheDeleted = new FicheMatiere();
        $this->setEntityId($ficheDeleted, 99);

        $mcccAlive = new Mccc();
        $mcccAlive->setFicheMatiere($ficheAlive);

        $mcccDeleted = new Mccc();
        $mcccDeleted->setFicheMatiere($ficheDeleted);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('isScheduledForDelete')->willReturnCallback(
            static fn(object $obj): bool => $obj === $ficheDeleted
        );
        $uow->expects($this->once())
            ->method('setOriginalEntityProperty')
            ->with(spl_object_id($ficheAlive), 'etatMccc', 'Complet');

        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('getTableName')->willReturn('fiche_matiere');
        $metadata->method('getColumnName')->willReturn('etat_mccc');

        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())
            ->method('update')
            ->with('fiche_matiere', ['etat_mccc' => 'Complet'], ['id' => 42]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('contains')->willReturnCallback(
            static fn(object $obj): bool => $obj === $ficheAlive || $obj === $ficheDeleted
        );
        $em->method('getClassMetadata')->willReturn($metadata);
        $em->method('getConnection')->willReturn($conn);
        // Crucial: postFlush must NOT trigger a nested $em->flush() before UnitOfWork postCommitCleanup()
        $em->expects($this->never())->method('flush');

        // Schedule alive via postPersist, and force deleted into ownersToFlush via preRemove when not yet scheduled
        $uowInitial = $this->createMock(UnitOfWork::class);
        $uowInitial->method('isScheduledForDelete')->willReturn(false);
        $emInitial = $this->createMock(EntityManagerInterface::class);
        $emInitial->method('getUnitOfWork')->willReturn($uowInitial);

        $listener->preRemove($mcccAlive, new PreRemoveEventArgs($mcccAlive, $emInitial));
        $listener->preRemove($mcccDeleted, new PreRemoveEventArgs($mcccDeleted, $emInitial));

        $listener->postFlush(new PostFlushEventArgs($em));

        $this->assertSame('Complet', $ficheAlive->getEtatMccc());
        $this->assertSame([], $listener->getOwnersToFlush());
    }

    private function setEntityId(object $entity, int $id): void
    {
        $prop = new ReflectionProperty($entity, 'id');
        $prop->setValue($entity, $id);
    }
}
