<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\AnneeUniversitaire;
use App\Entity\CampagneCollecte;
use App\Entity\User;
use App\Enums\CampagnePublicationTagEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class CampagneCollecteControllerTest extends WebTestCase
{
    public function testIndexDoesNotExposeConfigurePublicationModalAction(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $client->loginUser($admin);

        $client->request('GET', '/administration/campagne-collecte/');
        self::assertResponseIsSuccessful();

        $content = (string)$client->getResponse()->getContent();
        self::assertStringNotContainsString('/configure/publication', $content);
        self::assertStringNotContainsString('Configuration de la publication', $content);
    }

    private function getOrCreateAdmin(EntityManagerInterface $em): User
    {
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-campagne']);
        if ($admin instanceof User) {
            return $admin;
        }

        $admin = new User();
        $admin->setUsername('admin-test-campagne');
        $admin->setEmail('admin-campagne@univ-test.fr');
        $admin->setNom('Admin');
        $admin->setPrenom('Campagne');
        $admin->setRoles(['ROLE_ADMIN']);
        $em->persist($admin);
        $em->flush();

        return $admin;
    }

    public function testConfigurePublicationRouteIsRemoved(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $au = $this->getOrCreateAnneeUniversitaire($em);

        $campagne = (new CampagneCollecte())
            ->setLibelle('Campagne 404 Test ' . bin2hex(random_bytes(3)))
            ->setAnnee($au->getAnnee() ?? 2026)
            ->setAnneeUniversitaire($au)
            ->setCodeApogee('X')
            ->setCouleur('primary');
        $em->persist($campagne);
        $em->flush();

        try {
            $client->loginUser($admin);
            $client->request('GET', '/administration/campagne-collecte/' . $campagne->getId() . '/configure/publication');
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        } finally {
            $em->clear();
            $toDelete = $em->getRepository(CampagneCollecte::class)->find($campagne->getId());
            if ($toDelete instanceof CampagneCollecte) {
                $em->remove($toDelete);
                $em->flush();
            }
        }
    }

    private function getOrCreateAnneeUniversitaire(EntityManagerInterface $em): AnneeUniversitaire
    {
        $existing = $em->getRepository(AnneeUniversitaire::class)->findOneBy([]);
        if ($existing instanceof AnneeUniversitaire) {
            return $existing;
        }

        $au = (new AnneeUniversitaire())
            ->setLibelle('2026-2027')
            ->setAnnee(2026);
        $em->persist($au);
        $em->flush();

        return $au;
    }

    public function testNewAndEditManagePublicationTagAndEnablePublicationAndRejectDuplicateCurrentYearTag(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $au = $this->getOrCreateAnneeUniversitaire($em);
        $client->loginUser($admin);

        $existingCurrent = $em->getRepository(CampagneCollecte::class)->findOneBy([
            'publicationTag' => CampagnePublicationTagEnum::ANNEE_COURANTE->value,
        ]);
        $createdTempCurrent = null;
        if (!$existingCurrent instanceof CampagneCollecte) {
            $createdTempCurrent = (new CampagneCollecte())
                ->setLibelle('Campagne Courante Temp ' . bin2hex(random_bytes(3)))
                ->setAnnee($au->getAnnee() ?? 2026)
                ->setAnneeUniversitaire($au)
                ->setCodeApogee('C')
                ->setCouleur('primary')
                ->setPublicationTag(CampagnePublicationTagEnum::ANNEE_COURANTE->value);
            $em->persist($createdTempCurrent);
            $em->flush();
        }

        $libelle = 'Campagne Test ' . bin2hex(random_bytes(3));
        $createdId = null;

        try {
            $crawler = $client->request('GET', '/administration/campagne-collecte/ajouter');
            self::assertResponseIsSuccessful();

            $newHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('campagne_collecte[publicationTag]', $newHtml);
            self::assertStringContainsString('campagne_collecte[enablePublication]', $newHtml);

            $form = $crawler->selectButton('Enregistrer la campagne de collecte')->form([
                'campagne_collecte[libelle]' => $libelle,
                'campagne_collecte[anneeUniversitaire]' => (string)$au->getId(),
                'campagne_collecte[codeApogee]' => 'T',
                'campagne_collecte[couleur]' => 'primary',
                'campagne_collecte[defaut]' => '0',
                'campagne_collecte[publicationTag]' => CampagnePublicationTagEnum::ANNEE_ARCHIVEE->value,
                'campagne_collecte[enablePublication]' => '1',
            ]);
            $client->submit($form);
            self::assertResponseRedirects();

            $em->clear();
            $created = $em->getRepository(CampagneCollecte::class)->findOneBy(['libelle' => $libelle]);
            self::assertInstanceOf(CampagneCollecte::class, $created);
            $createdId = $created->getId();
            self::assertTrue($created->isEnablePublication());
            self::assertSame(CampagnePublicationTagEnum::ANNEE_ARCHIVEE->value, $created->getPublicationTag());

            // Show page displays active publication fields and omits deprecated ones
            $client->request('GET', '/administration/campagne-collecte/' . $createdId);
            self::assertResponseIsSuccessful();
            $showHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Année archivée', $showHtml);
            self::assertStringNotContainsString('Campagne consolidée', $showHtml);

            // Edit form rejects conflicting ANNEE_COURANTE tag
            $editCrawler = $client->request('GET', '/administration/campagne-collecte/' . $createdId . '/edit');
            self::assertResponseIsSuccessful();

            $conflictForm = $editCrawler->selectButton('Enregistrer la campagne de collecte')->form([
                'campagne_collecte[publicationTag]' => CampagnePublicationTagEnum::ANNEE_COURANTE->value,
                'campagne_collecte[enablePublication]' => '0',
            ]);
            $client->submit($conflictForm);
            self::assertResponseIsSuccessful();

            $conflictHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Ce statut de publication est déjà utilisé par une autre campagne.', $conflictHtml);

            $em->clear();
            $unchanged = $em->getRepository(CampagneCollecte::class)->find($createdId);
            self::assertInstanceOf(CampagneCollecte::class, $unchanged);
            self::assertSame(CampagnePublicationTagEnum::ANNEE_ARCHIVEE->value, $unchanged->getPublicationTag());

            // Valid edit updates enablePublication to false
            $editCrawler = $client->request('GET', '/administration/campagne-collecte/' . $createdId . '/edit');
            $validEditForm = $editCrawler->selectButton('Enregistrer la campagne de collecte')->form([
                'campagne_collecte[publicationTag]' => '',
                'campagne_collecte[enablePublication]' => '0',
            ]);
            $client->submit($validEditForm);
            self::assertResponseRedirects('/administration/campagne-collecte/' . $createdId);

            $em->clear();
            $updated = $em->getRepository(CampagneCollecte::class)->find($createdId);
            self::assertInstanceOf(CampagneCollecte::class, $updated);
            self::assertFalse($updated->isEnablePublication());
            self::assertNull($updated->getPublicationTag());
        } finally {
            $em->clear();
            if ($createdId !== null) {
                $toDelete = $em->getRepository(CampagneCollecte::class)->find($createdId);
                if ($toDelete instanceof CampagneCollecte) {
                    $em->remove($toDelete);
                }
            }
            if ($createdTempCurrent instanceof CampagneCollecte) {
                $tempDelete = $em->getRepository(CampagneCollecte::class)->find($createdTempCurrent->getId());
                if ($tempDelete instanceof CampagneCollecte) {
                    $em->remove($tempDelete);
                }
            }
            $em->flush();
        }
    }
}
