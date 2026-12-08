<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\DataTable\UserValidationAttenteDataTable;
use App\Entity\Composante;
use App\Entity\Etablissement;
use App\Entity\Profil;
use App\Entity\ProfilDroits;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Enums\CentreGestionEnum;
use App\Enums\PermissionEnum;
use App\Enums\RessourceEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Pentiminax\UX\DataTables\Test\DataTableTestCase;

final class UserProfilAttenteControllerTest extends DataTableTestCase
{
    public function testAdminSeesAllPendingRequestsIncludingNonValidatedDpe(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->beginTransaction();

        try {
            $suffix = bin2hex(random_bytes(4));

            $etablissement = (new Etablissement())
                ->setLibelle('Etablissement Test ' . $suffix);
            $em->persist($etablissement);

            $composante1 = (new Composante())
                ->setLibelle('Composante Un ' . $suffix)
                ->setSigle('C1-' . $suffix);
            $composante2 = (new Composante())
                ->setLibelle('Composante Deux ' . $suffix)
                ->setSigle('C2-' . $suffix);
            $em->persist($composante1);
            $em->persist($composante2);

            $profilComposante = (new Profil())
                ->setLibelle('DPE Test ' . $suffix)
                ->setCode('ROLE_DPE_TEST_' . $suffix)
                ->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);
            $em->persist($profilComposante);

            $admin = (new User())
                ->setUsername('admin_attente_' . $suffix)
                ->setEmail('admin_attente_' . $suffix . '@univ-reims.fr')
                ->setRoles(['ROLE_ADMIN'])
                ->setIsEnable(true)
                ->setIsValideAdministration(true);
            $admin->setNom('Admin');
            $admin->setPrenom('Test');
            $em->persist($admin);

            $adminProfil = (new UserProfil())
                ->setUser($admin)
                ->setProfil($profilComposante)
                ->setComposante($composante1);
            $em->persist($adminProfil);

            $pendingNonValidDpe = $this->createPendingUser(
                'pending_non_dpe_' . $suffix,
                'NonValidDpe',
                composante: $composante2,
                isValidDpe: false
            );
            $pendingValidDpe = $this->createPendingUser(
                'pending_valid_dpe_' . $suffix,
                'ValidDpe',
                composante: $composante1,
                isValidDpe: true
            );
            $pendingEtablissement = $this->createPendingUser(
                'pending_etab_' . $suffix,
                'EtabDemande',
                etablissement: $etablissement,
                isValidDpe: false
            );
            $enabledUser = $this->createPendingUser(
                'enabled_user_' . $suffix,
                'AlreadyEnabled',
                composante: $composante1,
                isValidDpe: true,
                isEnable: true,
                isValideAdministration: true
            );
            $deletedUser = $this->createPendingUser(
                'deleted_user_' . $suffix,
                'DeletedDemande',
                composante: $composante1,
                isValidDpe: false,
                isDeleted: true
            );

            foreach ([$pendingNonValidDpe, $pendingValidDpe, $pendingEtablissement, $enabledUser, $deletedUser] as $u) {
                $em->persist($u);
            }
            $em->flush();
            $em->refresh($admin);

            $client->loginUser($admin);
            $client->request('GET', '/utilisateurs/profils/attente-validation');
            self::assertResponseIsSuccessful();

            $response = $this->dataTable(UserValidationAttenteDataTable::class)
                ->length(100)
                ->search($suffix)
                ->fetch();

            $usernames = array_column($response->rows(), 'username');

            self::assertContains('pending_non_dpe_' . $suffix, $usernames);
            self::assertContains('pending_valid_dpe_' . $suffix, $usernames);
            self::assertContains('pending_etab_' . $suffix, $usernames);
            self::assertNotContains('enabled_user_' . $suffix, $usernames);
            self::assertNotContains('deleted_user_' . $suffix, $usernames);
        } finally {
            if ($em->getConnection()->isTransactionActive()) {
                $em->rollback();
            }
        }
    }

    private function createPendingUser(
        string         $username,
        string         $nom,
        ?Composante    $composante = null,
        ?Etablissement $etablissement = null,
        bool           $isValidDpe = false,
        bool           $isEnable = false,
        bool           $isValideAdministration = false,
        bool           $isDeleted = false,
    ): User
    {
        $user = (new User())
            ->setUsername($username)
            ->setEmail($username . '@univ-reims.fr')
            ->setDateDemande(new DateTime())
            ->setIsValidDpe($isValidDpe)
            ->setIsEnable($isEnable)
            ->setIsValideAdministration($isValideAdministration)
            ->setIsDeleted($isDeleted)
            ->setComposanteDemande($composante)
            ->setEtablissementDemande($etablissement);
        $user->setNom($nom);
        $user->setPrenom('Test');

        return $user;
    }

    public function testDpeUserOnlySeesPendingRequestsForTheirComposante(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->beginTransaction();

        try {
            $suffix = bin2hex(random_bytes(4));

            $etablissement = (new Etablissement())
                ->setLibelle('Etablissement DPE ' . $suffix);
            $em->persist($etablissement);

            $composante1 = (new Composante())
                ->setLibelle('Composante DPE 1 ' . $suffix)
                ->setSigle('D1-' . $suffix);
            $composante2 = (new Composante())
                ->setLibelle('Composante DPE 2 ' . $suffix)
                ->setSigle('D2-' . $suffix);
            $em->persist($composante1);
            $em->persist($composante2);

            $profilDpe = (new Profil())
                ->setLibelle('DPE ' . $suffix)
                ->setCode('ROLE_DPE_SCOPE_' . $suffix)
                ->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);
            $em->persist($profilDpe);

            $droit = (new ProfilDroits())
                ->setProfil($profilDpe)
                ->setPermission(PermissionEnum::MANAGE)
                ->setRessource(RessourceEnum::app_composante);
            $em->persist($droit);

            $dpeUser = (new User())
                ->setUsername('dpe_user_' . $suffix)
                ->setEmail('dpe_user_' . $suffix . '@univ-reims.fr')
                ->setIsEnable(true)
                ->setIsValideAdministration(true);
            $dpeUser->setNom('Dpe');
            $dpeUser->setPrenom('User');
            $em->persist($dpeUser);

            $composante1->setResponsableDpe($dpeUser);
            $userProfil = (new UserProfil())
                ->setUser($dpeUser)
                ->setProfil($profilDpe)
                ->setComposante($composante1);
            $em->persist($userProfil);

            $pendingC1 = $this->createPendingUser(
                'pending_c1_' . $suffix,
                'PendingC1',
                composante: $composante1,
                isValidDpe: false
            );
            $pendingC2 = $this->createPendingUser(
                'pending_c2_' . $suffix,
                'PendingC2',
                composante: $composante2,
                isValidDpe: false
            );
            $pendingEtab = $this->createPendingUser(
                'pending_etab_dpe_' . $suffix,
                'PendingEtab',
                etablissement: $etablissement,
                isValidDpe: false
            );

            foreach ([$pendingC1, $pendingC2, $pendingEtab] as $u) {
                $em->persist($u);
            }
            $em->flush();
            $em->refresh($dpeUser);

            $client->loginUser($dpeUser);
            $response = $this->dataTable(UserValidationAttenteDataTable::class)
                ->length(100)
                ->search($suffix)
                ->fetch();

            $usernames = array_column($response->rows(), 'username');

            self::assertContains('pending_c1_' . $suffix, $usernames);
            self::assertNotContains('pending_c2_' . $suffix, $usernames);
            self::assertNotContains('pending_etab_dpe_' . $suffix, $usernames);
        } finally {
            if ($em->getConnection()->isTransactionActive()) {
                $em->rollback();
            }
        }
    }
}
