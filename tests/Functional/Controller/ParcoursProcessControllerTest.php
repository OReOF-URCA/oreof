<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\DpeParcours;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ParcoursProcessControllerTest extends WebTestCase
{
    private function getOrCreateAdmin(): User
    {
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-process']);

        if ($admin === null) {
            $admin = new User();
            $admin->setUsername('admin-test-process');
            $admin->setEmail('admin-process@univ-test.fr');
            $admin->setNom('Admin');
            $admin->setPrenom('Process');
            $admin->setRoles(['ROLE_ADMIN']);
            $em->persist($admin);
            $em->flush();
        }

        return $admin;
    }

    public function testApplyModalRendersWithoutWarningWhenViewIsNull(): void
    {
        $client = static::createClient();
        $admin = $this->getOrCreateAdmin();
        $client->loginUser($admin);

        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $dpeParcours = $em->getRepository(DpeParcours::class)->findOneBy([]);

        if ($dpeParcours === null) {
            $this->markTestSkipped('Aucun DpeParcours disponible pour tester.');
        }

        // Appel de la modale pour une réouverture où TransitionModalViewBuilder retourne null
        $client->request('GET', sprintf('/parcours/v2/process/reouvrir/%d/reouvrir_tacite_mccc', $dpeParcours->getId()));

        $this->assertResponseIsSuccessful();
    }

    public function testApplyProcessUsesDpeParcoursCampagneForTimelineCheck(): void
    {
        $client = static::createClient();
        $admin = $this->getOrCreateAdmin();
        $client->loginUser($admin);

        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $sampleDpe = $em->getRepository(DpeParcours::class)->findOneBy([]);
        if ($sampleDpe === null || $sampleDpe->getParcours() === null || $sampleDpe->getFormation() === null) {
            self::markTestSkipped('Aucun DpeParcours complet disponible pour tester.');
        }

        $defaultCampagne = $em->getRepository(\App\Entity\CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(\App\Entity\CampagneCollecte::class)->findOneBy([]);

        $openCampagne = (new \App\Entity\CampagneCollecte())
            ->setLibelle('Campagne Process Open')
            ->setAnnee(2097)
            ->setCodeApogee('O')
            ->setDefaut(false)
            ->setAnneeUniversitaire($defaultCampagne?->getAnneeUniversitaire());
        $stepOpen = (new \App\Entity\TimelineDate())
            ->setLibelle('Maquettes Open')
            ->setIcone('ph:calendar')
            ->setInTimeline(true)
            ->setIsCfvu(false)
            ->setDateDebut(new \DateTime('-1 day'))
            ->setDate(new \DateTime('+1 day'))
            ->setModulesActifs([\App\Enums\CampagneModuleEnum::MAQUETTES]);
        $openCampagne->addTimelineDate($stepOpen);

        $closedCampagne = (new \App\Entity\CampagneCollecte())
            ->setLibelle('Campagne Process Closed')
            ->setAnnee(2096)
            ->setCodeApogee('C')
            ->setDefaut(false)
            ->setAnneeUniversitaire($defaultCampagne?->getAnneeUniversitaire());

        $dpeOpen = (new DpeParcours())
            ->setCampagneCollecte($openCampagne)
            ->setFormation($sampleDpe->getFormation())
            ->setParcours($sampleDpe->getParcours())
            ->setEtatValidation(['tacite_reconduction' => 1]);

        $dpeClosed = (new DpeParcours())
            ->setCampagneCollecte($closedCampagne)
            ->setFormation($sampleDpe->getFormation())
            ->setParcours($sampleDpe->getParcours())
            ->setEtatValidation(['tacite_reconduction' => 1]);

        $em->persist($openCampagne);
        $em->persist($closedCampagne);
        $em->persist($dpeOpen);
        $em->persist($dpeClosed);
        $em->flush();

        $openCampagneId = $openCampagne->getId();
        $closedCampagneId = $closedCampagne->getId();
        $dpeOpenId = $dpeOpen->getId();
        $dpeClosedId = $dpeClosed->getId();

        try {
            // Session sur la campagne fermée, mais le DpeParcours appartient à la campagne ouverte -> doit ouvrir la modale
            $client->request('GET', '/validation/administration/dpe');
            $session = $client->getRequest()->getSession();
            $session->set('campagneCollecte', $closedCampagneId);
            $session->save();

            $client->request('GET', sprintf('/parcours/v2/process/reouvrir/%d/reouvrir_tacite_mccc', $dpeOpenId));
            self::assertResponseIsSuccessful();
            $openContent = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('argumentaire', $openContent);
            self::assertStringNotContainsString('Aucune période de saisie configurée pour ce module.', $openContent);

            // Inversement : session sur la campagne ouverte, mais DpeParcours sur campagne fermée -> doit bloquer
            $session->set('campagneCollecte', $openCampagneId);
            $session->save();

            $client->request('GET', sprintf('/parcours/v2/process/reouvrir/%d/reouvrir_tacite_mccc', $dpeClosedId));
            self::assertResponseIsSuccessful();
            $closedContent = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Aucune période de saisie configurée pour ce module.', $closedContent);
        } finally {
            $em->clear();
            foreach ([$dpeOpenId, $dpeClosedId] as $id) {
                if ($id !== null && ($entity = $em->find(DpeParcours::class, $id)) !== null) {
                    $em->remove($entity);
                }
            }
            $em->flush();
            foreach ([$openCampagneId, $closedCampagneId] as $id) {
                if ($id !== null && ($camp = $em->find(\App\Entity\CampagneCollecte::class, $id)) !== null) {
                    $em->remove($camp);
                }
            }
            $em->flush();
        }
    }
}
