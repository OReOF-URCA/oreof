<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class PilotageParcoursDescriptifControllerTest extends WebTestCase
{
    public function testIndexShowsRecalculerButtonAndRecalculerAutoWorks(): void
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

        $crawler = $client->request('GET', '/administration/pilotage-descriptifs');
        self::assertResponseIsSuccessful();

        $formNode = $crawler->filter('form[action="/administration/pilotage-descriptifs/recalculer-auto"]');
        self::assertCount(1, $formNode);
        self::assertStringContainsString('Relancer le calcul des textes auto', $formNode->text());
        self::assertCount(1, $crawler->filter('a[href="/administration/pilotage-descriptifs/export"]'));

        $client->submit($formNode->form());
        self::assertResponseRedirects('/administration/pilotage-descriptifs');

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $content = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Calcul des descriptifs automatiques relanc', $content);
        self::assertStringContainsString('parcours (', $content);

        ob_start();
        $client->request('GET', '/administration/pilotage-descriptifs/export');
        ob_end_clean();
        self::assertResponseIsSuccessful();
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $client->getResponse()->headers->get('Content-Type')
        );
    }

    public function testRecalculerAutoRejectsInvalidCsrfToken(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        self::assertNotNull($admin);

        $client->loginUser($admin);
        $client->request('POST', '/administration/pilotage-descriptifs/recalculer-auto', [
            '_token' => 'invalid-token',
        ]);

        self::assertResponseRedirects('/administration/pilotage-descriptifs');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $content = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Jeton de s\u00e9curit\u00e9 invalide.', $content);
    }

    public function testRecalculerAutoAndExportDeniedForNonAdmin(): void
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
        $client->request('POST', '/administration/pilotage-descriptifs/recalculer-auto');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/administration/pilotage-descriptifs/export');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
