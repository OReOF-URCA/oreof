<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Service\McccCompletionChecker;
use App\TypeDiplome\TypeDiplomeHandlerInterface;
use App\TypeDiplome\TypeDiplomeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class McccCompletionCheckerTest extends TestCase
{
    public function testFicheMatiereWithNullParcoursFallsBackToTypeDiplome(): void
    {
        $checker = $this->createChecker(true);

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelleCourt('LICENCE');

        $fiche = new FicheMatiere();
        $fiche->setTypeDiplome($typeDiplome);

        $this->assertTrue($checker->isCompletedForOwner($fiche));
    }

    private function createChecker(bool $valid): McccCompletionChecker
    {
        $handler = $this->createMock(TypeDiplomeHandlerInterface::class);
        $handler->method('checkIfMcccValide')->willReturn($valid);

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

        return new McccCompletionChecker(new TypeDiplomeResolver($container));
    }

    public function testFicheMatiereWithNullParcoursFallsBackToElementConstitutifParcours(): void
    {
        $checker = $this->createChecker(true);

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelleCourt('MASTER');

        $formation = new Formation(null);
        $formation->setTypeDiplome($typeDiplome);

        $otherParcours = new Parcours($formation);

        $ec = new ElementConstitutif();
        $ec->setParcours($otherParcours);

        $fiche = new FicheMatiere();
        $fiche->addElementConstitutif($ec);

        $this->assertTrue($checker->isCompletedForOwner($fiche));
    }

    public function testFicheMatiereWithNoParcoursAndNoTypeDiplomeReturnsFalseInsteadOfThrowing(): void
    {
        $checker = $this->createChecker(true);

        $fiche = new FicheMatiere();

        $this->assertFalse($checker->isCompletedForOwner($fiche));
    }

    public function testElementConstitutifWithNullParcoursFallsBackToFicheMatiere(): void
    {
        $checker = $this->createChecker(true);

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelleCourt('BUT');

        $fiche = new FicheMatiere();
        $fiche->setTypeDiplome($typeDiplome);

        $ec = new ElementConstitutif();
        $ec->setFicheMatiere($fiche);

        $this->assertTrue($checker->isCompletedForOwner($ec));
    }
}
