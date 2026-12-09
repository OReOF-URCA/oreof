<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig\Components;

use App\DTO\Remplissage;
use App\Entity\Parcours;
use App\Service\LheoXMLv2;
use App\Twig\Components\ParcoursLheoStatus;
use PHPUnit\Framework\TestCase;

final class ParcoursLheoStatusTest extends TestCase
{
    public function testMountWithValidLheoAndFullRemplissage(): void
    {
        $remplissage = new Remplissage();
        $remplissage->setScore(10);
        $remplissage->setTotal(10);

        $parcours = new Parcours();
        $parcours->setRemplissage($remplissage);

        $lheoXml = $this->createMock(LheoXMLv2::class);
        $lheoXml->expects(self::once())
            ->method('isValidLHEO')
            ->with($parcours)
            ->willReturn(true);

        $component = new ParcoursLheoStatus($lheoXml);
        $component->parcours = $parcours;
        $component->postMount();

        self::assertTrue($component->valideLheo);
        self::assertSame(100.0, $component->percent);
    }

    public function testMountWithInvalidLheoAndPartialRemplissage(): void
    {
        $remplissage = new Remplissage();
        $remplissage->setScore(5);
        $remplissage->setTotal(10);

        $parcours = new Parcours();
        $parcours->setRemplissage($remplissage);

        $lheoXml = $this->createMock(LheoXMLv2::class);
        $lheoXml->expects(self::once())
            ->method('isValidLHEO')
            ->with($parcours)
            ->willReturn(false);

        $component = new ParcoursLheoStatus($lheoXml);
        $component->parcours = $parcours;
        $component->postMount();

        self::assertFalse($component->valideLheo);
        self::assertSame(50.0, $component->percent);
    }

    public function testMountFallsBackToFalseWhenLheoValidationThrows(): void
    {
        $remplissage = new Remplissage();
        $remplissage->setScore(10);
        $remplissage->setTotal(10);

        $parcours = new Parcours();
        $parcours->setRemplissage($remplissage);

        $lheoXml = $this->createMock(LheoXMLv2::class);
        $lheoXml->expects(self::once())
            ->method('isValidLHEO')
            ->with($parcours)
            ->willThrowException(new \RuntimeException('Missing data'));

        $component = new ParcoursLheoStatus($lheoXml);
        $component->parcours = $parcours;
        $component->postMount();

        self::assertFalse($component->valideLheo);
    }
}
