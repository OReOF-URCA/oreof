<?php

namespace App\Tests\Unit\Service;

use App\Classes\DataUserSession;
use App\Entity\CampagneCollecte;
use App\Entity\TimelineDate;
use App\Enums\CampagneModuleEnum;
use App\Repository\CampagneCollecteRepository;
use App\Service\CampagneAccessibilityService;
use DateTime;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

class CampagneAccessibilityServiceTest extends TestCase
{
    public function testIsModuleOpenReturnsTrueWhenDateIsWithinActiveStep(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();

        $step1 = new TimelineDate();
        $step1->setLibelle('Saisie de l\'offre');
        $step1->setDateDebut(new DateTime('2026-09-01'));
        $step1->setDate(new DateTime('2026-09-30'));
        $step1->setModulesActifs([CampagneModuleEnum::OFFRE_FORMATION]);

        $step2 = new TimelineDate();
        $step2->setLibelle('Descriptifs');
        $step2->setDateDebut(new DateTime('2026-10-01'));
        $step2->setDate(new DateTime('2026-10-31'));
        $step2->setModulesActifs([CampagneModuleEnum::DESCRIPTIFS]);

        $campagne->addTimelineDate($step1);
        $campagne->addTimelineDate($step2);

        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        $testDate = new DateTime('2026-09-15');
        $this->assertTrue($service->isModuleOpen(CampagneModuleEnum::OFFRE_FORMATION, $campagne, $testDate));
        $this->assertFalse($service->isModuleOpen(CampagneModuleEnum::DESCRIPTIFS, $campagne, $testDate));
        $this->assertFalse($service->isModuleOpen(CampagneModuleEnum::MAQUETTES, $campagne, $testDate));

        $testDateOctober = new DateTime('2026-10-15');
        $this->assertFalse($service->isModuleOpen(CampagneModuleEnum::OFFRE_FORMATION, $campagne, $testDateOctober));
        $this->assertTrue($service->isModuleOpen(CampagneModuleEnum::DESCRIPTIFS, $campagne, $testDateOctober));
    }

    public function testDpeModuleResolvesFromStringUsedInTemplates(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();

        $step = new TimelineDate();
        $step->setLibelle('Gestion du DPE');
        $step->setDateDebut(new DateTime('2026-10-01'));
        $step->setDate(new DateTime('2026-10-31'));
        $step->setModulesActifs([CampagneModuleEnum::DPE]);

        $campagne->addTimelineDate($step);

        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        $this->assertTrue($service->canUserEditModule('dpe', $campagne, new DateTime('2026-10-15')));
        $this->assertFalse($service->canUserEditModule('dpe', $campagne, new DateTime('2026-11-15')));
    }

    public function testAdminBypassAllowsEditingEvenWhenClosed(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();
        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        // Standard user (not admin) -> false
        $security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);
        $this->assertFalse($service->canUserEditModule(CampagneModuleEnum::OFFRE_FORMATION, $campagne));

        // Admin user -> true
        $securityAdmin = $this->createMock(Security::class);
        $securityAdmin->method('isGranted')->with('ROLE_ADMIN')->willReturn(true);
        $serviceAdmin = new CampagneAccessibilityService($dataUserSession, $securityAdmin, $repository);
        $this->assertTrue($serviceAdmin->canUserEditModule(CampagneModuleEnum::OFFRE_FORMATION, $campagne));
    }

    public function testGetModuleStatusReturnsAccurateMessages(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();

        $step = new TimelineDate();
        $step->setLibelle('Ouverture Offre');
        $step->setDateDebut(new DateTime('2026-11-01'));
        $step->setDate(new DateTime('2026-11-30'));
        $step->setModulesActifs([CampagneModuleEnum::OFFRE_FORMATION]);
        $campagne->addTimelineDate($step);

        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);
        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        $statusBefore = $service->getModuleStatus(CampagneModuleEnum::OFFRE_FORMATION, $campagne, new DateTime('2026-10-15'));
        $this->assertFalse($statusBefore['isOpen']);
        $this->assertStringContainsString('Ouverture prévue le 01/11/2026', $statusBefore['message']);

        $statusDuring = $service->getModuleStatus(CampagneModuleEnum::OFFRE_FORMATION, $campagne, new DateTime('2026-11-15'));
        $this->assertTrue($statusDuring['isOpen']);
        $this->assertStringContainsString('ouvert jusqu\'au 30/11/2026', $statusDuring['message']);

        $statusAfter = $service->getModuleStatus(CampagneModuleEnum::OFFRE_FORMATION, $campagne, new DateTime('2026-12-05'));
        $this->assertFalse($statusAfter['isOpen']);
        $this->assertStringContainsString('Période de saisie terminée', $statusAfter['message']);
    }

    public function testIsTimelineOpenReturnsTrueWhenAnyStepWithActiveModulesIsCurrent(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();

        $stepDescriptifs = new TimelineDate();
        $stepDescriptifs->setLibelle('Saisie des descriptifs');
        $stepDescriptifs->setDateDebut(new DateTime('2026-10-01'));
        $stepDescriptifs->setDate(new DateTime('2026-10-31'));
        $stepDescriptifs->setModulesActifs([CampagneModuleEnum::DESCRIPTIFS]);
        $campagne->addTimelineDate($stepDescriptifs);

        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);
        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        // Outside period
        $this->assertFalse($service->isTimelineOpen($campagne, new DateTime('2026-09-15')));

        // During Descriptifs period (dpe is closed, but timeline is open!)
        $this->assertTrue($service->isTimelineOpen($campagne, new DateTime('2026-10-15')));
        $this->assertFalse($service->isModuleOpen(CampagneModuleEnum::DPE, $campagne, new DateTime('2026-10-15')));
    }

    public function testCanUserEditTimelineAdminBypass(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();
        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);

        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        $security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);
        $this->assertFalse($service->canUserEditTimeline($campagne, new DateTime('2026-09-15')));

        $securityAdmin = $this->createMock(Security::class);
        $securityAdmin->method('isGranted')->with('ROLE_ADMIN')->willReturn(true);
        $serviceAdmin = new CampagneAccessibilityService($dataUserSession, $securityAdmin, $repository);
        $this->assertTrue($serviceAdmin->canUserEditTimeline($campagne, new DateTime('2026-09-15')));
    }

    public function testCanExecuteTransitionAccordingToTimeline(): void
    {
        $dataUserSession = $this->createMock(DataUserSession::class);
        $security = $this->createMock(Security::class);
        $repository = $this->createMock(CampagneCollecteRepository::class);

        $campagne = new CampagneCollecte();
        $stepDescriptifs = new TimelineDate();
        $stepDescriptifs->setLibelle('Enrichissement des descriptifs');
        $stepDescriptifs->setDateDebut(new DateTime('2026-10-01'));
        $stepDescriptifs->setDate(new DateTime('2026-10-31'));
        $stepDescriptifs->setModulesActifs([CampagneModuleEnum::DESCRIPTIFS]);
        $campagne->addTimelineDate($stepDescriptifs);

        $dataUserSession->method('getCampagneCollecte')->willReturn($campagne);
        $service = new CampagneAccessibilityService($dataUserSession, $security, $repository);

        $currentDate = new DateTime('2026-10-15');

        // reouvrir_tacite_sans_cfvu requires descriptifs (open) -> true, not hidden
        $this->assertTrue($service->canExecuteTransition('reouvrir_tacite_sans_cfvu', [
            'timeline_modules' => ['descriptifs'],
            'type' => 'reouvrir',
        ], $campagne, $currentDate));
        $this->assertFalse($service->shouldHideTransition('reouvrir_tacite_sans_cfvu', [
            'timeline_modules' => ['descriptifs'],
            'type' => 'reouvrir',
        ], $campagne, $currentDate));

        // valider_tacite_composante requires maquettes or mccc (closed in Phase 1) and has hide_when_timeline_closed: true
        $validerTaciteMeta = [
            'timeline_modules' => ['maquettes', 'mccc'],
            'hide_when_timeline_closed' => true,
            'type' => 'valider',
        ];
        $this->assertFalse($service->canExecuteTransition('valider_tacite_composante', $validerTaciteMeta, $campagne, $currentDate));
        $this->assertTrue($service->shouldHideTransition('valider_tacite_composante', $validerTaciteMeta, $campagne, $currentDate));

        // reouvrir_tacite_mccc requires maquettes or mccc (closed) -> disabled, NOT hidden
        $this->assertFalse($service->canExecuteTransition('reouvrir_tacite_mccc', [
            'timeline_modules' => ['maquettes', 'mccc'],
            'type' => 'reouvrir',
        ], $campagne, $currentDate));
        $this->assertFalse($service->shouldHideTransition('reouvrir_tacite_mccc', [
            'timeline_modules' => ['maquettes', 'mccc'],
            'type' => 'reouvrir',
        ], $campagne, $currentDate));

        $reason = $service->getTransitionDisabledReason('reouvrir_tacite_mccc', [
            'timeline_modules' => ['maquettes', 'mccc'],
            'type' => 'reouvrir',
        ], $campagne, $currentDate);
        $this->assertNotNull($reason);
        $this->assertNotEmpty($reason);

        // Phase 2 : ouverture maquettes -> valider_tacite_composante autorisé et visible
        $stepMaquettes = new TimelineDate();
        $stepMaquettes->setLibelle('Saisie des maquettes');
        $stepMaquettes->setDateDebut(new DateTime('2026-11-01'));
        $stepMaquettes->setDate(new DateTime('2026-11-30'));
        $stepMaquettes->setModulesActifs([CampagneModuleEnum::MAQUETTES]);
        $campagne->addTimelineDate($stepMaquettes);

        $phase2Date = new DateTime('2026-11-15');
        $this->assertTrue($service->canExecuteTransition('valider_tacite_composante', $validerTaciteMeta, $campagne, $phase2Date));
        $this->assertFalse($service->shouldHideTransition('valider_tacite_composante', $validerTaciteMeta, $campagne, $phase2Date));
    }
}
