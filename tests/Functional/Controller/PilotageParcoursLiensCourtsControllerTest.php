<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class PilotageParcoursLiensCourtsControllerTest extends WebTestCase
{
    public function testIndexShowsExportButtonAndExportWorks(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($campagne);

        $client->loginUser($admin);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());

        $crawler = $client->request('GET', '/administration/pilotage-liens-courts');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/administration/pilotage-liens-courts/export"]'));

        ob_start();
        $client->request('GET', '/administration/pilotage-liens-courts/export');
        ob_end_clean();
        self::assertResponseIsSuccessful();
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $client->getResponse()->headers->get('Content-Type')
        );
    }

    public function testExportDeniedForNonAdmin(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $user = $em->getRepository(User::class)->findOneBy(['username' => 'user-descriptif-test']);
        if ($user === null) {
            $user = (new User())
                ->setUsername('user-descriptif-test')
                ->setEmail('user-descriptif@oreof.invalid')
                ->setRoles(['ROLE_USER']);
            $user->setNom('User');
            $user->setPrenom('Test');
            $em->persist($user);
            $em->flush();
        }

        $client->loginUser($user);
        $client->request('GET', '/administration/pilotage-liens-courts/export');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
