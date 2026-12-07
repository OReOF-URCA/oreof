<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Classes\GetDateConseilComposante;
use App\Classes\GetHistorique;
use App\Command\PublishValidParcoursCommand;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\HistoriqueParcours;
use App\Entity\Parcours;
use App\Entity\User;
use App\Repository\CampagneCollecteRepository;
use App\Repository\DpeParcoursRepository;
use App\Repository\UserRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Workflow\WorkflowInterface;

final class PublishValidParcoursCommandTest extends TestCase
{
    public function testDateIsTodayAppliesEligibleTransitionsAndWritesHistorique(): void
    {
        $campagne = new CampagneCollecte();
        $admin = new User();

        $today = new DateTime('today');
        $yesterday = new DateTime('yesterday');
        $tomorrow = new DateTime('tomorrow');

        $dpeOffreDue = (new DpeParcours())
            ->setParcours(new Parcours())
            ->setEtatPublication(['a_publier_offre' => 1])
            ->setDatePublicationOffre($yesterday);

        $dpeReoffreDue = (new DpeParcours())
            ->setParcours(new Parcours())
            ->setEtatPublication(['a_republier_offre' => 1])
            ->setDatePublicationOffre($today);

        $dpeMaquettesDueWithoutOffreDate = (new DpeParcours())
            ->setParcours(new Parcours())
            ->setEtatPublication(['a_publier_maquettes' => 1])
            ->setDatePublicationMaquettes($today)
            ->setDatePublicationOffre(null);

        $dpeFutureIgnored = (new DpeParcours())
            ->setParcours(new Parcours())
            ->setEtatPublication(['a_publier_offre' => 1])
            ->setDatePublicationOffre($tomorrow);

        $dpeIneligibleIgnored = (new DpeParcours())
            ->setParcours(new Parcours())
            ->setEtatPublication(['a_publier_maquettes' => 1])
            ->setDatePublicationMaquettes($today);

        $campagneRepo = $this->createStub(CampagneCollecteRepository::class);
        $campagneRepo->method('findOneBy')->willReturn($campagne);

        $dpeRepo = $this->createStub(DpeParcoursRepository::class);
        $dpeRepo->method('findBy')->willReturn([
            $dpeOffreDue,
            $dpeReoffreDue,
            $dpeMaquettesDueWithoutOffreDate,
            $dpeFutureIgnored,
            $dpeIneligibleIgnored,
        ]);

        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('findOneBy')->willReturn($admin);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class): mixed => match ($class) {
                CampagneCollecte::class => $campagneRepo,
                DpeParcours::class => $dpeRepo,
                User::class => $userRepo,
                default => null,
            }
        );

        $persistedHistoriques = [];
        $em->expects($this->exactly(3))
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persistedHistoriques): void {
                $persistedHistoriques[] = $entity;
            });
        $em->expects($this->once())->method('flush');

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturnCallback(
            static fn(object $subject, string $transition): bool => $subject !== $dpeIneligibleIgnored
        );

        $appliedTransitions = [];
        $workflow->expects($this->exactly(3))
            ->method('apply')
            ->willReturnCallback(static function (object $subject, string $transition) use (&$appliedTransitions): \Symfony\Component\Workflow\Marking {
                $appliedTransitions[] = [$subject, $transition];

                return new \Symfony\Component\Workflow\Marking();
            });

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())->method('appendToFile');

        $getHistorique = $this->createStub(GetHistorique::class);
        $command = new PublishValidParcoursCommand(
            new GetDateConseilComposante($getHistorique),
            $em,
            $workflow,
            $getHistorique,
            $filesystem,
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['--date-is-today' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('Il y a 3 parcours à traiter.', $tester->getDisplay());
        self::assertSame('publier_offre', $appliedTransitions[0][1]);
        self::assertSame('republier_offre', $appliedTransitions[1][1]);
        self::assertSame('publier_maquettes', $appliedTransitions[2][1]);
        self::assertNotNull($dpeMaquettesDueWithoutOffreDate->getDatePublicationOffre());
        self::assertCount(3, $persistedHistoriques);
        self::assertInstanceOf(HistoriqueParcours::class, $persistedHistoriques[0]);
        self::assertSame('a_publier_offre', $persistedHistoriques[0]->getEtape());
        self::assertSame('a_republier_offre', $persistedHistoriques[1]->getEtape());
        self::assertSame('a_publier_maquettes', $persistedHistoriques[2]->getEtape());
    }

    public function testWithoutOptionsReturnsInvalid(): void
    {
        $getHistorique = $this->createStub(GetHistorique::class);
        $command = new PublishValidParcoursCommand(
            new GetDateConseilComposante($getHistorique),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(WorkflowInterface::class),
            $getHistorique,
            $this->createStub(Filesystem::class),
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::INVALID, $exitCode);
    }

    public function testExportMissingFiltersExcludeOffreOnlyPublishedParcours(): void
    {
        $parcoursTaciteOffrePubliee = new Parcours();
        $dpeTaciteOffre = (new DpeParcours())
            ->setParcours($parcoursTaciteOffrePubliee)
            ->setEtatValidation(['tacite_reconduction' => 1])
            ->setEtatPublication(['publie_offre' => 1]);
        $parcoursTaciteOffrePubliee->addDpeParcour($dpeTaciteOffre);

        $parcoursValideCfvu = new Parcours();
        $dpeCfvu = (new DpeParcours())
            ->setParcours($parcoursValideCfvu)
            ->setEtatValidation(['valide_cfvu' => 1])
            ->setEtatPublication(['non_publie' => 1]);
        $parcoursValideCfvu->addDpeParcour($dpeCfvu);

        $parcoursMaquettesPubliees = new Parcours();
        $dpeMaquettes = (new DpeParcours())
            ->setParcours($parcoursMaquettesPubliees)
            ->setEtatValidation(['valide_ses' => 1])
            ->setEtatPublication(['publie_maquettes' => 1]);
        $parcoursMaquettesPubliees->addDpeParcour($dpeMaquettes);

        $getHistorique = $this->createStub(GetHistorique::class);
        $getHistorique->method('getHistoriqueParcoursLastStep')->willReturn(null);

        $command = new PublishValidParcoursCommand(
            new GetDateConseilComposante($getHistorique),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(WorkflowInterface::class),
            $getHistorique,
            $this->createStub(Filesystem::class),
        );

        $all = [$parcoursTaciteOffrePubliee, $parcoursValideCfvu, $parcoursMaquettesPubliees];

        $noCfvu = array_values($command->filterParcoursForMissingExport($all, 'no-cfvu-date'));
        self::assertSame([$parcoursValideCfvu, $parcoursMaquettesPubliees], $noCfvu);

        $noConseil = array_values($command->filterParcoursForMissingExport($all, 'no-conseil-date'));
        self::assertSame([$parcoursValideCfvu, $parcoursMaquettesPubliees], $noConseil);
    }
}
