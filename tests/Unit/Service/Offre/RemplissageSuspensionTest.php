<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Offre;

use App\DTO\Remplissage;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Service\Offre\RemplissageSuspension;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;

final class RemplissageSuspensionTest extends TestCase
{
    public function testSansRecalculSuspendsPreFlushUpdateRemplissageOnEntities(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $args = new PreFlushEventArgs($em);

        $formation = new Formation();
        $initialRemplissage = new Remplissage();
        $initialRemplissage->score = 7;
        $initialRemplissage->total = 10;
        $formation->setRemplissage($initialRemplissage);

        $parcours = new Parcours();
        $parcours->setRemplissage($initialRemplissage);

        $fiche = new FicheMatiere();
        $fiche->setRemplissage($initialRemplissage);

        self::assertFalse(RemplissageSuspension::estSuspenduGlobalement());

        RemplissageSuspension::sansRecalcul(function () use ($formation, $parcours, $fiche, $args): void {
            self::assertTrue(RemplissageSuspension::estSuspenduGlobalement());

            RemplissageSuspension::sansRecalcul(static function (): void {
                self::assertTrue(RemplissageSuspension::estSuspenduGlobalement());
            });
            self::assertTrue(RemplissageSuspension::estSuspenduGlobalement());

            $formation->updateRemplissage($args);
            $parcours->updateRemplissage($args);
            $fiche->updateRemplissage($args);
        });

        self::assertFalse(RemplissageSuspension::estSuspenduGlobalement());
        self::assertSame(7, $formation->getRemplissage()->score);
        self::assertSame(10, $formation->getRemplissage()->total);
        self::assertSame(7, $parcours->getRemplissage()->score);
        self::assertSame(10, $parcours->getRemplissage()->total);
        self::assertSame(7, $fiche->getRemplissage()->score);
        self::assertSame(10, $fiche->getRemplissage()->total);
    }

    public function testSansRecalculRestoresStateAfterException(): void
    {
        try {
            RemplissageSuspension::sansRecalcul(static function (): void {
                throw new \RuntimeException('boom');
            });
            self::fail('Exception attendue');
        } catch (\RuntimeException) {
            self::assertFalse(RemplissageSuspension::estSuspenduGlobalement());
        }
    }

    public function testSuspendreSuspendsLoadedEntitiesInIdentityMap(): void
    {
        $formation = new Formation();
        $initial = new Remplissage();
        $initial->score = 5;
        $initial->total = 8;
        $formation->setRemplissage($initial);

        $parcours = new Parcours();
        $parcours->setRemplissage($initial);

        $fiche = new FicheMatiere();
        $fiche->setRemplissage($initial);

        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getIdentityMap')->willReturn([
            Formation::class => [$formation],
            Parcours::class => [$parcours],
            FicheMatiere::class => [$fiche],
        ]);
        $uow->method('getScheduledEntityInsertions')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);

        $suspension = new RemplissageSuspension($em);
        $suspension->suspendre();

        $args = new PreFlushEventArgs($em);
        $formation->updateRemplissage($args);
        $parcours->updateRemplissage($args);
        $fiche->updateRemplissage($args);

        self::assertSame(5, $formation->getRemplissage()->score);
        self::assertSame(5, $parcours->getRemplissage()->score);
        self::assertSame(5, $fiche->getRemplissage()->score);
    }
}
