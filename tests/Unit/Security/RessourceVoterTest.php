<?php

namespace App\Tests\Unit\Security;

use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\Etablissement;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\Profil;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Enums\CentreGestionEnum;
use App\Enums\PermissionEnum;
use App\Enums\TypeModificationDpeEnum;
use App\Repository\ProfilDroitsRepository;
use App\Repository\UserProfilRepository;
use App\Security\Voter\RessourceVoter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Workflow\WorkflowInterface;

class RessourceVoterTest extends TestCase
{
    private WorkflowInterface&MockObject $dpeParcoursWorkflow;
    private WorkflowInterface&MockObject $ficheWorkflow;
    private Security&MockObject $security;
    private UserProfilRepository&MockObject $userProfilRepository;
    private ProfilDroitsRepository&MockObject $profilDroitsRepository;
    private RessourceVoter $voter;

    protected function setUp(): void
    {
        $this->dpeParcoursWorkflow = $this->createMock(WorkflowInterface::class);
        $this->ficheWorkflow = $this->createMock(WorkflowInterface::class);
        $this->security = $this->createMock(Security::class);
        $this->userProfilRepository = $this->createMock(UserProfilRepository::class);
        $this->profilDroitsRepository = $this->createMock(ProfilDroitsRepository::class);

        $this->voter = new RessourceVoter(
            $this->dpeParcoursWorkflow,
            $this->ficheWorkflow,
            $this->security,
            $this->userProfilRepository,
            $this->profilDroitsRepository
        );
    }

    public function testSupportsEntityDirectlyAndStringAndLegacyArray(): void
    {
        $parcours = new Parcours(null);
        $formation = new Formation(null);
        $fiche = new FicheMatiere();

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        // Anon user -> ACCESS_DENIED
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcours, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $fiche, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'composante', ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, ['route' => 'app_parcours', 'subject' => $parcours], ['EDIT']));

        // Unsupported attribute -> ACCESS_ABSTAIN
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $parcours, ['UNKNOWN_ATTR']));
    }

    public function testAdminCanAccessGenericString(): void
    {
        $user = new User();
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(true);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'composante', ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'formation', ['EDIT']));
    }

    public function testAdminCanEditFormationWhenOpen(): void
    {
        $user = new User();
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(true);

        $formation = new Formation(null);
        $formation->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $formation, ['EDIT']));

        $closedFormation = new Formation(null);
        $closedFormation->setEtatReconduction(TypeModificationDpeEnum::NON_OUVERTURE);
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $closedFormation, ['EDIT']));
    }

    public function testUserWithParcoursProfileCanEditHisParcoursDuringRedaction(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(42);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $parcours = new Parcours(null);
        $dpeParcours = new DpeParcours();
        $dpeParcours->setParcours($parcours);
        $dpeParcours->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION);
        $parcours->addDpeParcour($dpeParcours);

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_PARCOURS);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setParcours($parcours);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        $this->profilDroitsRepository->method('hasDroit')
            ->willReturnCallback(fn($p, $droit, $r) => $droit === 'edit');

        $this->dpeParcoursWorkflow->method('can')
            ->willReturnCallback(fn($subject, $transition) => $transition === 'valider_parcours');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcours, ['EDIT']));
    }

    public function testUserCannotEditParcoursFromAnotherScope(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(42);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $parcoursA = new Parcours(null);
        $parcoursB = new Parcours(null);

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_PARCOURS);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setParcours($parcoursA);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        $this->profilDroitsRepository->method('hasDroit')->willReturn(true);

        // Accessing parcours B should be denied
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcoursB, ['EDIT']));
    }

    public function testResponsableDpeCanManageEditAndShowHisComposante(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(10);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $composanteA = new Composante();
        $composanteB = new Composante();

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setComposante($composanteA);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        // Le profil a uniquement 'manage' sur app_composante
        $this->profilDroitsRepository->method('hasDroit')
            ->willReturnCallback(function (Profil $p, string $droit, string $route) use ($profil) {
                return $p === $profil && $droit === 'manage' && $route === 'app_composante';
            });

        // 1. Accès générique 'composante' pour le menu
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => 'composante'], ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => 'composante'], ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => 'composante'], ['MANAGE']));

        // 2. Accès sur son instance composante A
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => $composanteA], ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => $composanteA], ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => $composanteA], ['MANAGE']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $composanteA, ['SHOW']));

        // 3. Accès sur une autre composante B refusé
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, ['route' => 'app_composante', 'subject' => $composanteB], ['SHOW']));
    }

    public function testResponsableDpeCanEditParcoursInHisComposanteWhenOpen(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(10);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $composante = new Composante();
        $formation = new Formation(null);
        $formation->setComposantePorteuse($composante);

        $parcours = new Parcours($formation);
        $dpeParcours = new DpeParcours();
        $dpeParcours->setParcours($parcours);
        $dpeParcours->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION);
        $dpeParcours->setEtatValidation(['en_cours_redaction' => 1]);
        $parcours->addDpeParcour($dpeParcours);

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setComposante($composante);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        // DPE has 'edit' droit on app_composante
        $this->profilDroitsRepository->method('hasDroit')
            ->willReturnCallback(function (Profil $p, string $droit, string $route) use ($profil) {
                return $p === $profil && in_array($droit, ['edit', 'show'], true) && $route === 'app_composante';
            });

        // Direct vote on Parcours entity
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcours, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcours, ['SHOW']));

        // Direct vote on DpeParcours entity
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $dpeParcours, ['EDIT']));
    }

    public function testResponsableDpeCanEditParcoursInTaciteReconduction(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(10);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $composante = new Composante();
        $formation = new Formation(null);
        $formation->setComposantePorteuse($composante);

        $parcours = new Parcours($formation);
        $dpeParcours = new DpeParcours();
        $dpeParcours->setParcours($parcours);
        $dpeParcours->setEtatReconduction(TypeModificationDpeEnum::OUVERT);
        $dpeParcours->setEtatValidation(['tacite_reconduction' => 1]);
        $parcours->addDpeParcour($dpeParcours);

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setComposante($composante);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        $this->profilDroitsRepository->method('hasDroit')
            ->willReturnCallback(function (Profil $p, string $droit, string $route) use ($profil) {
                return $p === $profil && in_array($droit, ['manage', 'show', 'edit'], true) && $route === 'app_composante';
            });

        $transitionMock = $this->createMock(\Symfony\Component\Workflow\Transition::class);
        $this->dpeParcoursWorkflow->method('getEnabledTransitions')->with($dpeParcours)->willReturn([$transitionMock]);

        // Direct vote on Parcours / DpeParcours entity: MANAGE is granted
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcours, ['MANAGE']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $dpeParcours, ['MANAGE']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcours, ['SHOW']));

        // EDIT is denied until reopened
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcours, ['EDIT']));
    }

    public function testResponsableDpeCanEditMultiparcoursFormationWithNullEtatReconduction(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(10);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $composante = new Composante();
        $formation = new Formation(null);
        $formation->setHasParcours(true);
        $formation->setComposantePorteuse($composante);
        $formation->setEtatReconduction(null);

        $profil = new Profil();
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);
        $userProfil->setComposante($composante);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);

        $this->profilDroitsRepository->method('hasDroit')
            ->willReturnCallback(function (Profil $p, string $droit, string $route) use ($profil) {
                return $p === $profil && in_array($droit, ['edit', 'show'], true) && $route === 'app_composante';
            });

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $formation, ['EDIT']));
    }

    public function testSaisieGeneriqueEtablissementCanShowAndEditNonClassiqueFormationAndParcours(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(99);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $profil = new Profil();
        $profil->setCode('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION');
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);
        $this->profilDroitsRepository->method('hasDroit')->willReturn(false);

        $formation = new Formation(null);
        $formation->setClassique(false);
        $formation->setHasParcours(true);
        $formation->setEtatReconduction(TypeModificationDpeEnum::OUVERT);

        $parcoursEditable = new Parcours($formation);
        $dpeEditable = new DpeParcours();
        $dpeEditable->setParcours($parcoursEditable);
        $dpeEditable->setFormation($formation);
        $dpeEditable->setEtatReconduction(TypeModificationDpeEnum::OUVERT);
        $dpeEditable->setEtatValidation(['en_cours_redaction' => 1]);
        $parcoursEditable->addDpeParcour($dpeEditable);

        $parcoursLocked = new Parcours($formation);
        $dpeLocked = new DpeParcours();
        $dpeLocked->setParcours($parcoursLocked);
        $dpeLocked->setFormation($formation);
        $dpeLocked->setEtatReconduction(TypeModificationDpeEnum::OUVERT);
        $dpeLocked->setEtatValidation(['soumis_central' => 1]);
        $parcoursLocked->addDpeParcour($dpeLocked);

        $this->dpeParcoursWorkflow->method('can')->willReturn(true);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $formation, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $formation, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['MANAGE']));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcoursEditable, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcoursEditable, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $dpeEditable, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcoursEditable, ['MANAGE']));

        // Locked parcours: SHOW is allowed, EDIT is denied
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, $parcoursLocked, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcoursLocked, ['EDIT']));
    }

    public function testSaisieGeneriqueEtablissementCannotAccessClassiqueFormation(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(99);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $profil = new Profil();
        $profil->setCode('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION');
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);
        $this->profilDroitsRepository->method('hasDroit')->willReturn(false);

        $formation = new Formation(null);
        $formation->setClassique(true);
        $formation->setEtatReconduction(TypeModificationDpeEnum::OUVERT);

        $parcours = new Parcours($formation);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['EDIT']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcours, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $parcours, ['EDIT']));
    }

    public function testSaisieGeneriqueNonEtablissementCannotAccessNonClassiqueFormation(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(99);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->security->method('isGranted')->with('ROLE_ADMIN')->willReturn(false);

        $profil = new Profil();
        $profil->setCode('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION');
        $profil->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userProfil = new UserProfil();
        $userProfil->setUser($user);
        $userProfil->setProfil($profil);

        $this->userProfilRepository->method('findBy')->with(['user' => $user])->willReturn([$userProfil]);
        $this->profilDroitsRepository->method('hasDroit')->willReturn(false);

        $formation = new Formation(null);
        $formation->setClassique(false);
        $formation->setEtatReconduction(TypeModificationDpeEnum::OUVERT);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['SHOW']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, $formation, ['EDIT']));
    }
}

