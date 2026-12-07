<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\DTO\WorkFlowData;
use App\Entity\ChangeRf;
use App\Entity\Composante;
use App\Entity\Etablissement;
use App\Entity\Formation;
use App\Entity\NotificationListe;
use App\Entity\Parcours;
use App\Entity\Profil;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Entity\WorkflowRoleNotificationConfig;
use App\Enums\CentreGestionEnum;
use App\Repository\EtablissementRepository;
use App\Repository\NotificationListeRepository;
use App\Repository\UserProfilRepository;
use App\Repository\WorkflowRoleNotificationConfigRepository;
use App\Workflow\RecipientResolver;
use App\Workflow\WorkflowNotificationCatalog;
use PHPUnit\Framework\TestCase;

final class RecipientResolverTest extends TestCase
{
    public function testResolveRecipientsResolvesAllCentreScopesAndDeduplicates(): void
    {
        $composante = $this->createMock(Composante::class);
        $formation = $this->createMock(Formation::class);
        $parcours = $this->createMock(Parcours::class);
        $etablissement = $this->createMock(Etablissement::class);

        $workFlowData = $this->createMock(WorkFlowData::class);
        $workFlowData->composante = $composante;
        $workFlowData->formation = $formation;
        $workFlowData->parcours = $parcours;
        $workFlowData->method('getEtablissement')->willReturn($etablissement);

        $pCompo = (new Profil())->setLibelle('DPE')->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);
        $pForm = (new Profil())->setLibelle('RF')->setCentre(CentreGestionEnum::CENTRE_GESTION_FORMATION);
        $pParc = (new Profil())->setLibelle('RP')->setCentre(CentreGestionEnum::CENTRE_GESTION_PARCOURS);
        $pEtab = (new Profil())->setLibelle('CFVU')->setCentre(CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT);
        $pNull = (new Profil())->setLibelle('Admin')->setCentre(CentreGestionEnum::CENTRE_GESTION_NULL);

        $notifRepo = $this->createMock(NotificationListeRepository::class);
        $notifRepo->expects($this->once())
            ->method('findBy')
            ->with(['workflow' => 'dpeParcours', 'step' => 'valider_rf'])
            ->willReturn([
                (new NotificationListe())->setProfil($pCompo)->setWorkflow('dpeParcours')->setStep('valider_rf'),
                (new NotificationListe())->setProfil($pForm)->setWorkflow('dpeParcours')->setStep('valider_rf'),
                (new NotificationListe())->setProfil($pParc)->setWorkflow('dpeParcours')->setStep('valider_rf'),
                (new NotificationListe())->setProfil($pEtab)->setWorkflow('dpeParcours')->setStep('valider_rf'),
                (new NotificationListe())->setProfil($pNull)->setWorkflow('dpeParcours')->setStep('valider_rf'),
            ]);

        $userA = $this->makeUserWithId(1, 'a@univ.fr');
        $userB = $this->makeUserWithId(2, 'b@univ.fr');
        $userC = $this->makeUserWithId(3, 'c@univ.fr');
        $userD = $this->makeUserWithId(4, 'd@univ.fr');
        $userE = $this->makeUserWithId(5, 'e@univ.fr');
        $userF = $this->makeUserWithId(6, 'f@univ.fr');

        $userProfilRepo = $this->createMock(UserProfilRepository::class);
        $userProfilRepo->method('findBy')
            ->willReturnCallback(static function (array $criteria) use ($composante, $formation, $parcours, $etablissement, $pCompo, $pForm, $pParc, $pEtab, $pNull, $userA, $userB, $userC, $userD, $userE, $userF): array {
                $profil = $criteria['profil'] ?? null;
                if ($profil === $pCompo && ($criteria['composante'] ?? null) === $composante) {
                    return [(new UserProfil())->setUser($userA), (new UserProfil())->setUser($userB)];
                }
                if ($profil === $pForm && ($criteria['formation'] ?? null) === $formation) {
                    return [(new UserProfil())->setUser($userB), (new UserProfil())->setUser($userC)];
                }
                if ($profil === $pParc && ($criteria['parcours'] ?? null) === $parcours) {
                    return [(new UserProfil())->setUser($userD)];
                }
                if ($profil === $pEtab && ($criteria['etablissement'] ?? null) === $etablissement) {
                    return [(new UserProfil())->setUser($userE)];
                }
                if ($profil === $pNull && count($criteria) === 1) {
                    return [(new UserProfil())->setUser($userF)];
                }

                return [];
            });

        $roleConfigRepo = $this->createMock(WorkflowRoleNotificationConfigRepository::class);
        $roleConfigRepo->method('getRolesFor')->willReturn(null);

        $resolver = new RecipientResolver($userProfilRepo, $notifRepo, $roleConfigRepo);
        $result = $resolver->resolveRecipients('dpeParcours', 'valider_rf', $workFlowData);

        $this->assertSame([$userA, $userB, $userC, $userD, $userE, $userF], $result['recipients']);
        $this->assertSame([], $result['directEmails']);
        $this->assertSame([], $result['copies']);
    }

    public function testResolveRecipientsSkipsMissingEntityRelationsWithoutError(): void
    {
        $workFlowData = $this->createMock(WorkFlowData::class);
        $workFlowData->composante = null;
        $workFlowData->formation = null;
        $workFlowData->parcours = null;

        $pCompo = (new Profil())->setLibelle('DPE')->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);
        $pForm = (new Profil())->setLibelle('RF')->setCentre(CentreGestionEnum::CENTRE_GESTION_FORMATION);
        $pParc = (new Profil())->setLibelle('RP')->setCentre(CentreGestionEnum::CENTRE_GESTION_PARCOURS);

        $notifRepo = $this->createMock(NotificationListeRepository::class);
        $notifRepo->method('findBy')->willReturn([
            (new NotificationListe())->setProfil($pCompo),
            (new NotificationListe())->setProfil($pForm),
            (new NotificationListe())->setProfil($pParc),
        ]);

        $userProfilRepo = $this->createMock(UserProfilRepository::class);
        $userProfilRepo->expects($this->never())->method('findBy');

        $resolver = new RecipientResolver($userProfilRepo, $notifRepo);
        $result = $resolver->resolveRecipients('fiche', 'valider_fiche_compo', $workFlowData);

        $this->assertSame([], $result['recipients']);
    }

    public function testResolveRecipientsResolvesSpecialTokensCopiesAndLegacyRfFallback(): void
    {
        $ancien = $this->makeUserWithId(11, 'ancien@univ.fr');
        $nouveau = $this->makeUserWithId(12, 'nouveau@univ.fr');
        $sesUser = $this->makeUserWithId(13, 'ses@univ.fr');

        $changeRf = $this->createMock(ChangeRf::class);
        $changeRf->method('getAncienResponsable')->willReturn($ancien);
        $changeRf->method('getNouveauResponsable')->willReturn($nouveau);

        $workFlowData = $this->createMock(WorkFlowData::class);
        $workFlowData->changeRf = $changeRf;
        $workFlowData->method('getEmailOreof')->willReturn('oreof@univ.fr');
        $workFlowData->method('getEmailCentral')->willReturn('cfvu@univ.fr');

        $pEtab = (new Profil())->setLibelle('SES')->setCentre(CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT);

        $notifRepo = $this->createMock(NotificationListeRepository::class);
        $notifRepo->expects($this->exactly(2))
            ->method('findBy')
            ->willReturnCallback(static function (array $criteria) use ($pEtab): array {
                if (($criteria['workflow'] ?? null) === 'changeRf') {
                    return [];
                }
                if (($criteria['workflow'] ?? null) === 'rf') {
                    return [(new NotificationListe())->setProfil($pEtab)];
                }

                return [];
            });

        $etablissement = $this->createMock(Etablissement::class);
        $etabRepo = $this->createMock(EtablissementRepository::class);
        $etabRepo->method('findOneBy')->willReturn($etablissement);

        $userProfilRepo = $this->createMock(UserProfilRepository::class);
        $userProfilRepo->method('findBy')
            ->willReturn([(new UserProfil())->setUser($sesUser)]);

        $cfg = (new WorkflowRoleNotificationConfig())
            ->setWorkflowName('changeRf')
            ->setPlaceName('valider_conseil')
            ->setDestinataires([
                WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF,
                WorkflowNotificationCatalog::RECIPIENT_EMAIL_CENTRAL,
                WorkflowNotificationCatalog::RECIPIENT_CHANGE_RF_ANCIEN,
                WorkflowNotificationCatalog::RECIPIENT_CHANGE_RF_NOUVEAU,
                'direct@univ.fr',
                'invalid-email',
            ])
            ->setCopies([
                WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF,
                'cc@univ.fr',
                'CC@univ.fr',
            ]);

        $roleConfigRepo = $this->createMock(WorkflowRoleNotificationConfigRepository::class);
        $roleConfigRepo->expects($this->once())
            ->method('getRolesFor')
            ->with('changeRf', 'valider_conseil')
            ->willReturn($cfg);

        $resolver = new RecipientResolver($userProfilRepo, $notifRepo, $roleConfigRepo, $etabRepo);
        $result = $resolver->resolveRecipients('rf', 'valider_conseil', $workFlowData);

        $this->assertSame([$sesUser, $ancien, $nouveau], $result['recipients']);
        $this->assertSame(['oreof@univ.fr', 'cfvu@univ.fr', 'direct@univ.fr'], $result['directEmails']);
        $this->assertSame(['oreof@univ.fr', 'cc@univ.fr'], $result['copies']);
    }

    private function makeUserWithId(int $id, string $email): User
    {
        $user = (new User())->setEmail($email);
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setValue($user, $id);

        return $user;
    }
}
