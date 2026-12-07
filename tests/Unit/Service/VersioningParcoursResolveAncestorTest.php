<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Parcours;
use App\Entity\ParcoursVersioning;
use App\Repository\ParcoursVersioningRepository;
use App\Service\VersioningParcours;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

final class VersioningParcoursResolveAncestorTest extends TestCase
{
    public function testResolvesFirstCfvuVersionAcrossAncestorChain(): void
    {
        $pN2 = new Parcours();
        $this->setId($pN2, 10);
        $pN1 = (new Parcours())->setParcoursOrigineCopie($pN2);
        $this->setId($pN1, 20);
        $pN = (new Parcours())->setParcoursOrigineCopie($pN1);
        $this->setId($pN, 30);

        $cfvuVersionN2 = (new ParcoursVersioning())->setParcours($pN2)->setCvfuFlag(true);

        $repo = $this->createMock(ParcoursVersioningRepository::class);
        $repo->method('findLastCfvuVersion')->willReturnCallback(
            static fn(Parcours $p): array => match ($p->getId()) {
                20 => [],
                10 => [$cfvuVersionN2],
                default => [],
            }
        );

        $service = $this->createService($repo);

        self::assertSame($cfvuVersionN2, $service->resolveLastCfvuAncestorVersion($pN));
    }

    public function testStopsOnCyclesAndReturnsNullWhenNoCfvuAncestorExists(): void
    {
        $p1 = new Parcours();
        $this->setId($p1, 1);
        $p2 = (new Parcours())->setParcoursOrigineCopie($p1);
        $this->setId($p2, 2);
        $p1->setParcoursOrigineCopie($p2); // cycle

        $repo = $this->createMock(ParcoursVersioningRepository::class);
        $repo->expects($this->exactly(2))
            ->method('findLastCfvuVersion')
            ->willReturn([]);

        $service = $this->createService($repo);

        self::assertNull($service->resolveLastCfvuAncestorVersion($p2));
    }

    private function createService(ParcoursVersioningRepository $repo): VersioningParcours
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);

        return new VersioningParcours(
            $em,
            new Filesystem(),
            new TypeDiplomeResolver($this->createStub(ContainerInterface::class)),
        );
    }

    private function setId(Parcours $parcours, int $id): void
    {
        $ref = new \ReflectionProperty(Parcours::class, 'id');
        $ref->setValue($parcours, $id);
    }
}
