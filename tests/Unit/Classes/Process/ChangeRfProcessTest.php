<?php

namespace App\Tests\Unit\Classes\Process;

use App\Classes\Process\ChangeRfProcess;
use App\DTO\Remplissage;
use App\Entity\AnneeUniversitaire;
use App\Entity\CampagneCollecte;
use App\Entity\ChangeRf;
use App\Entity\Formation;
use App\Entity\Profil;
use App\Entity\User;
use App\Enums\TypeRfEnum;
use App\Events\AddCentreFormationEvent;
use App\Repository\FormationRepository;
use App\Repository\ProfilRepository;
use App\Service\Offre\RemplissageSuspension;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ChangeRfProcessTest extends TestCase
{
    public function testGetLigneeFormationsStopsAtAnneeMin(): void
    {
        $profilRepository = $this->createStub(ProfilRepository::class);
        $formationRepository = $this->createStub(FormationRepository::class);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $translator = $this->createStub(TranslatorInterface::class);
        $workflow = $this->createStub(WorkflowInterface::class);

        $process = new ChangeRfProcess(
            $profilRepository,
            $formationRepository,
            $entityManager,
            $eventDispatcher,
            $translator,
            $workflow,
        );

        // Année 2023
        $annee2023 = new AnneeUniversitaire();
        $annee2023->setAnnee(2023);
        $campagne2023 = new CampagneCollecte();
        $campagne2023->setAnneeUniversitaire($annee2023);

        $f2023 = new Formation();
        $f2023->setDpe($campagne2023);
        $remplissage2023 = new Remplissage();
        $remplissage2023->score = 3;
        $remplissage2023->total = 6;
        $f2023->setRemplissage($remplissage2023);
        $this->setId($f2023, 101);

        // Année 2024
        $annee2024 = new AnneeUniversitaire();
        $annee2024->setAnnee(2024);
        $campagne2024 = new CampagneCollecte();
        $campagne2024->setAnneeUniversitaire($annee2024);

        $f2024 = new Formation();
        $f2024->setDpe($campagne2024);
        $f2024->setFormationOrigineCopie($f2023);
        $this->setId($f2024, 102);

        // Année 2025 (formation courante)
        $annee2025 = new AnneeUniversitaire();
        $annee2025->setAnnee(2025);
        $campagne2025 = new CampagneCollecte();
        $campagne2025->setAnneeUniversitaire($annee2025);

        $f2025 = new Formation();
        $f2025->setDpe($campagne2025);
        $f2025->setFormationOrigineCopie($f2024);
        $this->setId($f2025, 103);

        $formationRepository->method('findBy')->willReturn([]);

        // Si anneeMin = 2025 : ne doit pas remonter à 2024 ni 2023
        $lignee2025 = $process->getLigneeFormations($f2025, 2025);
        $this->assertCount(1, $lignee2025);
        $this->assertSame(103, $lignee2025[0]->getId());

        // Si anneeMin = 2024 : remonte à 2024 mais s'arrête avant 2023 (et suspend 2023 déjà chargée)
        $lignee2024 = $process->getLigneeFormations($f2025, 2024);
        $this->assertCount(2, $lignee2024);
        $ids = array_map(fn(Formation $f) => $f->getId(), $lignee2024);
        $this->assertContains(103, $ids);
        $this->assertContains(102, $ids);
        $this->assertNotContains(101, $ids);

        $f2023->updateRemplissage(new PreFlushEventArgs($entityManager));
        $this->assertSame(3, $f2023->getRemplissage()->score);

        // Si anneeMin = null : remonte tout l'historique
        $ligneeAll = $process->getLigneeFormations($f2025, null);
        $this->assertCount(3, $ligneeAll);
    }

    public function testCompleteValidatedChangeRfSuspendsRemplissageForAllTransitions(): void
    {
        $profilRepository = $this->createStub(ProfilRepository::class);
        $formationRepository = $this->createStub(FormationRepository::class);
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $translator = $this->createStub(TranslatorInterface::class);

        $workflow = $this->createStub(WorkflowInterface::class);
        $workflow->method('getMarking')->willReturn(new Marking(['soumis_ses' => 1]));

        $formation = new Formation();
        $remplissage = new Remplissage();
        $remplissage->score = 6;
        $remplissage->total = 12;
        $formation->setRemplissage($remplissage);

        $changeRf = (new ChangeRf())->setFormation($formation);
        $user = new User();

        $suspendedDuringFlush = false;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('flush')
            ->willReturnCallback(static function () use (&$suspendedDuringFlush): void {
                $suspendedDuringFlush = RemplissageSuspension::estSuspenduGlobalement();
            });

        $process = new ChangeRfProcess(
            $profilRepository,
            $formationRepository,
            $entityManager,
            $eventDispatcher,
            $translator,
            $workflow,
        );

        $process->completeValidatedChangeRf($changeRf, $user, 'soumis_conseil');

        $this->assertTrue($suspendedDuringFlush);
        $this->assertFalse(RemplissageSuspension::estSuspenduGlobalement());

        $formation->updateRemplissage(new PreFlushEventArgs($entityManager));
        $this->assertSame(6, $formation->getRemplissage()->score);
    }

    public function testCompleteReservedChangeRfSuspendsRemplissage(): void
    {
        $profilRepository = $this->createStub(ProfilRepository::class);
        $formationRepository = $this->createStub(FormationRepository::class);
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $translator = $this->createStub(TranslatorInterface::class);
        $workflow = $this->createStub(WorkflowInterface::class);

        $formation = new Formation();
        $remplissage = new Remplissage();
        $remplissage->score = 2;
        $remplissage->total = 5;
        $formation->setRemplissage($remplissage);

        $changeRf = (new ChangeRf())->setFormation($formation);
        $user = new User();

        $suspendedDuringFlush = false;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('flush')
            ->willReturnCallback(static function () use (&$suspendedDuringFlush): void {
                $suspendedDuringFlush = RemplissageSuspension::estSuspenduGlobalement();
            });

        $process = new ChangeRfProcess(
            $profilRepository,
            $formationRepository,
            $entityManager,
            $eventDispatcher,
            $translator,
            $workflow,
        );

        $process->completeReservedChangeRf($changeRf, $user, 'soumis_ses');

        $this->assertTrue($suspendedDuringFlush);
        $this->assertFalse(RemplissageSuspension::estSuspenduGlobalement());

        $formation->updateRemplissage(new PreFlushEventArgs($entityManager));
        $this->assertSame(2, $formation->getRemplissage()->score);
    }

    public function testCompleteValidatedChangeRfUpdatesResponsableBeforeAddEvent(): void
    {
        $profil = (new Profil())->setCode('ROLE_RESP_FORMATION');
        $profilRepository = $this->createStub(ProfilRepository::class);
        $profilRepository->method('findOneBy')->willReturn($profil);

        $formationRepository = $this->createStub(FormationRepository::class);
        $formationRepository->method('findBy')->willReturn([]);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $translator = $this->createStub(TranslatorInterface::class);

        $workflow = $this->createStub(WorkflowInterface::class);
        $workflow->method('getMarking')->willReturn(new Marking(['soumis_cfvu' => 1]));

        $ancien = new User();
        $ancien->setNom('Ancien');
        $ancien->setPrenom('Resp');
        $nouveau = new User();
        $nouveau->setNom('Nouveau');
        $nouveau->setPrenom('Resp');

        $formation = new Formation();
        $formation->setResponsableMention($ancien);
        $this->setId($formation, 200);

        $changeRf = (new ChangeRf())
            ->setFormation($formation)
            ->setTypeRf(TypeRfEnum::RF)
            ->setAncienResponsable($ancien)
            ->setNouveauResponsable($nouveau);

        $observedResponsables = [];
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->exactly(3))
            ->method('dispatch')
            ->willReturnCallback(static function (object $event, ?string $eventName = null) use (&$observedResponsables, $formation): object {
                if (in_array($eventName, [AddCentreFormationEvent::REMOVE_CENTRE_FORMATION, AddCentreFormationEvent::ADD_CENTRE_FORMATION], true)) {
                    $observedResponsables[$eventName] = $formation->getResponsableMention();
                }

                return $event;
            });

        $process = new ChangeRfProcess(
            $profilRepository,
            $formationRepository,
            $entityManager,
            $eventDispatcher,
            $translator,
            $workflow,
        );

        $process->completeValidatedChangeRf($changeRf, $nouveau, 'soumis_ses');

        $this->assertSame($ancien, $observedResponsables[AddCentreFormationEvent::REMOVE_CENTRE_FORMATION] ?? null);
        $this->assertSame($nouveau, $observedResponsables[AddCentreFormationEvent::ADD_CENTRE_FORMATION] ?? null);
        $this->assertSame($nouveau, $formation->getResponsableMention());
    }

    private function setId(Formation $formation, int $id): void
    {
        $reflection = new \ReflectionProperty(Formation::class, 'id');
        $reflection->setValue($formation, $id);
    }
}
