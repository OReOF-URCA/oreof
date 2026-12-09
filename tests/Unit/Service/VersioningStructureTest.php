<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\DTO\StructureParcours;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Service\VersioningStructure;
use App\TypeDiplome\NonClassique\NonClassiqueHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class VersioningStructureTest extends TestCase
{
    public function testStructureParcoursInitializesHeuresEctsFormationByDefault(): void
    {
        $dto = new StructureParcours();

        $this->assertSame(0.0, $dto->heuresEctsFormation->sommeFormationEcts);
        $this->assertSame(0.0, $dto->heuresEctsFormation->sommeFormationTotalPres());
    }

    public function testCalculDiffWorksForNonClassiqueHandler(): void
    {
        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Non Classique');

        $handler = new NonClassiqueHandler();
        $dtoOrigine = $handler->calcul($parcours);
        $dtoNouveau = $handler->calcul($parcours);

        $diff = (new VersioningStructure())
            ->setDto($dtoOrigine, $dtoNouveau)
            ->calculDiff();

        $this->assertArrayHasKey('heuresEctsFormation', $diff);
        $this->assertArrayHasKey('sommeFormationEcts', $diff['heuresEctsFormation']);
    }

    public function testCalculDiffHandlesUninitializedHeuresEctsFormationSafely(): void
    {
        $ref = new ReflectionClass(StructureParcours::class);
        /** @var StructureParcours $dtoOrigine */
        $dtoOrigine = $ref->newInstanceWithoutConstructor();
        $dtoOrigine->semestres = [];

        /** @var StructureParcours $dtoNouveau */
        $dtoNouveau = $ref->newInstanceWithoutConstructor();
        $dtoNouveau->semestres = [];

        $diff = (new VersioningStructure())
            ->setDto($dtoOrigine, $dtoNouveau)
            ->calculDiff();

        $this->assertArrayHasKey('heuresEctsFormation', $diff);
        $this->assertArrayHasKey('sommeFormationTotalPresDist', $diff['heuresEctsFormation']);
    }
}
