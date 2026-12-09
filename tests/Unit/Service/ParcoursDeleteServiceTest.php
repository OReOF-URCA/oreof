<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\DTO\ParcoursDeleteAnalysis;
use App\Entity\Adresse;
use App\Entity\Contact;
use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\Semestre;
use App\Entity\SemestreMutualisable;
use App\Entity\SemestreParcours;
use App\Entity\Ue;
use App\Entity\UeMutualisable;
use App\Entity\ValidationIssue;
use App\Service\Parcours\ParcoursDeleteService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Symfony\Bundle\SecurityBundle\Security;

final class ParcoursDeleteServiceTest extends TestCase
{
    public function testAnalyzeParcoursWithoutDependencies(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);
        $repo = $this->createMock(EntityRepository::class);

        $em->method('getRepository')->willReturn($repo);
        $repo->method('findBy')->willReturn([]);
        $repo->method('count')->willReturn(0);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Isolé');

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $analysis = $service->analyze($parcours);

        $this->assertInstanceOf(ParcoursDeleteAnalysis::class, $analysis);
        $this->assertFalse($analysis->hasSharedDependencies());
        $this->assertSame(0, $analysis->getSharedDependenciesCount());
    }

    public function testAnalyzeParcoursWithSharedSemestre(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $smRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours avec mutualisation');

        $semestre = new Semestre();
        $semestre->setOrdre(1);

        $sm = new SemestreMutualisable();
        $sm->setParcours($parcours);
        $sm->setSemestre($semestre);

        // Simuler un autre semestre raccroché à ce SemestreMutualisable
        $otherSemestre = new Semestre();
        $sm->getSemestres()->add($otherSemestre);

        $em->method('getRepository')->willReturnCallback(function (string $class) use ($smRepo, $generalRepo) {
            if ($class === SemestreMutualisable::class) {
                return $smRepo;
            }
            return $generalRepo;
        });

        $smRepo->method('findBy')->willReturn([$sm]);
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $analysis = $service->analyze($parcours);

        $this->assertTrue($analysis->hasSharedDependencies());
        $this->assertGreaterThan(0, $analysis->getSharedDependenciesCount());

        $types = array_column($analysis->sharedDependencies, 'type');
        $this->assertContains('semestres_mutualises', $types);
    }

    public function testDeleteWithoutForceThrowsWhenSharedDependenciesExist(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $smRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Bloquant');

        $sm = new SemestreMutualisable();
        $sm->setParcours($parcours);
        $sm->getSemestres()->add(new Semestre());

        $em->method('getRepository')->willReturnCallback(function (string $class) use ($smRepo, $generalRepo) {
            if ($class === SemestreMutualisable::class) {
                return $smRepo;
            }
            return $generalRepo;
        });

        $smRepo->method('findBy')->willReturn([$sm]);
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('dépendances partagées ont été détectées');

        $service->delete($parcours, force: false);
    }

    public function testDeleteWithForceProceedsWhenSharedDependenciesExist(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $repo = $this->createMock(EntityRepository::class);
        $em->method('getRepository')->willReturn($repo);
        $repo->method('findBy')->willReturn([]);
        $repo->method('count')->willReturn(0);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours A Supprimer');

        $em->expects($this->atLeastOnce())->method('remove');
        $em->expects($this->once())->method('flush');

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $service->delete($parcours, force: true);
    }

    public function testDeleteDetachesContactsAndClonedAdresses(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours avec contacts');

        $originalAdresse = new Adresse();
        $originalAdresse->setVille('Reims');

        $clonedAdresse = new Adresse();
        $clonedAdresse->setVille('Reims Copie');
        $clonedAdresse->setAdresseOrigineCopie($originalAdresse);

        $childClonedAdresse = new Adresse();
        $childClonedAdresse->setVille('Reims Enfant');
        $childClonedAdresse->setAdresseOrigineCopie($clonedAdresse);

        $contact = new Contact();
        $contact->setNom('Dupont');
        $contact->setAdresse($clonedAdresse);
        $parcours->getContacts()->add($contact);

        $adresseRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $em->method('getRepository')->willReturnCallback(function (string $class) use ($adresseRepo, $generalRepo) {
            if ($class === Adresse::class) {
                return $adresseRepo;
            }
            return $generalRepo;
        });

        $adresseRepo->method('findBy')->willReturnCallback(function (array $criteria) use ($childClonedAdresse) {
            if (isset($criteria['adresseOrigineCopie'])) {
                return [$childClonedAdresse];
            }
            return [];
        });
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $em->expects($this->atLeastOnce())->method('remove');
        $em->expects($this->once())->method('flush');

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $service->delete($parcours, force: true);

        // Assert that links were broken/detached
        $this->assertNull($clonedAdresse->getAdresseOrigineCopie());
        $this->assertNull($childClonedAdresse->getAdresseOrigineCopie());
    }

    public function testDeleteDetachesSemestreUeEcFicheOrigineCopieAndValidationIssues(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours N');

        $semestre = new Semestre();
        $semestre->setOrdre(1);
        $semestreOrigine = new Semestre();
        $semestre->setSemestreOrigineCopie($semestreOrigine);

        $semestreCopieN1 = new Semestre();
        $semestreCopieN1->setSemestreOrigineCopie($semestre);

        $issue = new ValidationIssue();
        $semestre->addValidationIssue($issue);

        $ue = new Ue();
        $ue->setSemestre($semestre);
        $semestre->addUe($ue);
        $ueCopieN1 = new Ue();
        $ueCopieN1->setUeOrigineCopie($ue);

        $ec = new ElementConstitutif();
        $ec->setParcours($parcours);
        $ec->setUe($ue);
        $ue->addElementConstitutif($ec);
        $ecCopieN1 = new ElementConstitutif();
        $ecCopieN1->setEcOrigineCopie($ec);

        $fiche = new FicheMatiere();
        $fiche->setParcours($parcours);
        $ficheCopieN1 = new FicheMatiere();
        $ficheCopieN1->setFicheMatiereOrigineCopie($fiche);

        $sp = new SemestreParcours($semestre, $parcours);
        $parcours->addSemestreParcour($sp);
        $semestre->addSemestreParcour($sp);

        $semestreRepo = $this->createMock(EntityRepository::class);
        $ueRepo = $this->createMock(EntityRepository::class);
        $ecRepo = $this->createMock(EntityRepository::class);
        $fmRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $em->method('getRepository')->willReturnCallback(function (string $class) use (
            $semestreRepo,
            $ueRepo,
            $ecRepo,
            $fmRepo,
            $generalRepo
        ) {
            return match ($class) {
                Semestre::class => $semestreRepo,
                Ue::class => $ueRepo,
                ElementConstitutif::class => $ecRepo,
                FicheMatiere::class => $fmRepo,
                default => $generalRepo,
            };
        });

        $semestreRepo->method('findBy')->willReturnCallback(
            fn(array $criteria) => isset($criteria['semestreOrigineCopie']) ? [$semestreCopieN1] : []
        );
        $ueRepo->method('findBy')->willReturnCallback(
            fn(array $criteria) => isset($criteria['ueOrigineCopie']) ? [$ueCopieN1] : []
        );
        $ecRepo->method('findBy')->willReturnCallback(function (array $criteria) use ($ec, $ecCopieN1) {
            if (isset($criteria['parcours'])) {
                return [$ec];
            }
            if (isset($criteria['ecOrigineCopie'])) {
                return [$ecCopieN1];
            }
            return [];
        });
        $fmRepo->method('findBy')->willReturnCallback(function (array $criteria) use ($fiche, $ficheCopieN1) {
            if (isset($criteria['parcours'])) {
                return [$fiche];
            }
            if (isset($criteria['ficheMatiereOrigineCopie'])) {
                return [$ficheCopieN1];
            }
            return [];
        });
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $removed = [];
        $em->expects($this->atLeastOnce())->method('remove')->willReturnCallback(function (object $entity) use (&$removed): void {
            $removed[] = $entity;
        });
        $em->expects($this->once())->method('flush');

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $service->delete($parcours, force: true);

        $this->assertNull($semestre->getSemestreOrigineCopie());
        $this->assertNull($semestreCopieN1->getSemestreOrigineCopie());
        $this->assertNull($ueCopieN1->getUeOrigineCopie());
        $this->assertNull($ecCopieN1->getEcOrigineCopie());
        $this->assertNull($ficheCopieN1->getFicheMatiereOrigineCopie());
        $this->assertContains($issue, $removed);
        $this->assertContains($semestre, $removed);
    }

    public function testAnalyzePopulatesConcreteTargetParcoursInDetails(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);

        $smRepo = $this->createMock(EntityRepository::class);
        $umRepo = $this->createMock(EntityRepository::class);
        $fmRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $formation = new Formation(null);
        $parcoursSource = new Parcours($formation);
        $parcoursSource->setLibelle('Parcours Source');

        $parcoursCible = new Parcours($formation);
        $parcoursCible->setLibelle('Parcours Cible A');

        $semSource = (new Semestre())->setOrdre(1);
        $sm = new SemestreMutualisable();
        $sm->setParcours($parcoursSource);
        $sm->setSemestre($semSource);

        $semHooked = (new Semestre())->setOrdre(1);
        $spHooked = new SemestreParcours($semHooked, $parcoursCible);
        $semHooked->addSemestreParcour($spHooked);
        $sm->getSemestres()->add($semHooked);

        $ueSource = (new Ue())->setOrdre(1)->setLibelle('UE Source')->setSemestre($semSource);
        $um = new UeMutualisable();
        $um->setParcours($parcoursSource);
        $um->setUe($ueSource);

        $ueHooked = (new Ue())->setOrdre(1)->setSemestre($semHooked);
        $um->getUes()->add($ueHooked);

        $fiche = (new FicheMatiere())->setLibelle('Cours Partagé')->setParcours($parcoursSource);
        $ecHooked = (new ElementConstitutif())->setParcours($parcoursCible)->setFicheMatiere($fiche);
        $fiche->addElementConstitutif($ecHooked);

        $em->method('getRepository')->willReturnCallback(function (string $class) use ($smRepo, $umRepo, $fmRepo, $generalRepo) {
            return match ($class) {
                SemestreMutualisable::class => $smRepo,
                UeMutualisable::class => $umRepo,
                FicheMatiere::class => $fmRepo,
                default => $generalRepo,
            };
        });
        $smRepo->method('findBy')->willReturn([$sm]);
        $umRepo->method('findBy')->willReturn([$um]);
        $fmRepo->method('findBy')->willReturn([$fiche]);
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $analysis = $service->analyze($parcoursSource);

        $this->assertCount(3, $analysis->sharedDependencies);
        $this->assertStringContainsString('Parcours Cible A', $analysis->sharedDependencies[0]['details'][0] ?? '');
        $this->assertStringContainsString('Parcours Cible A', $analysis->sharedDependencies[1]['details'][0] ?? '');
        $this->assertStringContainsString('Parcours Cible A', $analysis->sharedDependencies[2]['details'][0] ?? '');
    }

    public function testDeleteClearsCyclicRaccrocheReferencesViaDbalWhenIdsPresent(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $security = $this->createMock(Security::class);
        $conn = $this->createMock(Connection::class);

        $formation = new Formation(null);
        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Cycle');

        $sm = new SemestreMutualisable();
        $sm->setParcours($parcours);
        (new ReflectionProperty($sm, 'id'))->setValue($sm, 101);

        $hookedSem = new Semestre();
        $hookedSem->setSemestreRaccroche($sm);

        $um = new UeMutualisable();
        $um->setParcours($parcours);
        (new ReflectionProperty($um, 'id'))->setValue($um, 202);

        $hookedUe = new Ue();
        $hookedUe->setUeRaccrochee($um);

        $smRepo = $this->createMock(EntityRepository::class);
        $semestreRepo = $this->createMock(EntityRepository::class);
        $umRepo = $this->createMock(EntityRepository::class);
        $ueRepo = $this->createMock(EntityRepository::class);
        $generalRepo = $this->createMock(EntityRepository::class);

        $em->method('getRepository')->willReturnCallback(function (string $class) use ($smRepo, $semestreRepo, $umRepo, $ueRepo, $generalRepo) {
            return match ($class) {
                SemestreMutualisable::class => $smRepo,
                Semestre::class => $semestreRepo,
                UeMutualisable::class => $umRepo,
                Ue::class => $ueRepo,
                default => $generalRepo,
            };
        });

        $smRepo->method('findBy')->willReturn([$sm]);
        $semestreRepo->method('findBy')->willReturnCallback(
            static fn(array $c): array => isset($c['semestreRaccroche']) ? [$hookedSem] : []
        );
        $umRepo->method('findBy')->willReturn([$um]);
        $ueRepo->method('findBy')->willReturnCallback(
            static fn(array $c): array => isset($c['ueRaccrochee']) ? [$hookedUe] : []
        );
        $generalRepo->method('findBy')->willReturn([]);
        $generalRepo->method('count')->willReturn(0);

        $em->method('getConnection')->willReturn($conn);
        $em->expects($this->once())
            ->method('wrapInTransaction')
            ->willReturnCallback(static function (callable $fn) use ($em) {
                return $fn($em);
            });

        $executedQueries = [];
        $conn->expects($this->exactly(2))
            ->method('executeStatement')
            ->willReturnCallback(function (string $sql, array $params, array $types) use (&$executedQueries): int {
                $executedQueries[] = [$sql, $params, $types];

                return 1;
            });
        $em->expects($this->once())->method('flush');

        $service = new ParcoursDeleteService($em, new NullLogger(), $security);
        $service->delete($parcours, force: true);

        $this->assertNull($hookedSem->getSemestreRaccroche());
        $this->assertNull($hookedUe->getUeRaccrochee());
        $this->assertSame([[101]], $executedQueries[0][1]);
        $this->assertSame([ArrayParameterType::INTEGER], $executedQueries[0][2]);
        $this->assertSame([[202]], $executedQueries[1][1]);
        $this->assertSame([ArrayParameterType::INTEGER], $executedQueries[1][2]);
    }
}
