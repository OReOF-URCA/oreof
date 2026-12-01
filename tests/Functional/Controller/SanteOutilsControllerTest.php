<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SanteOutilsControllerTest extends WebTestCase
{
    public function testIndexRequiresAdminAndDisplaysDiagnosticsForAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/administration/sante-outils');
        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);

        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        if (!$admin instanceof User) {
            self::markTestSkipped('Fixture admin-test absente dans la base de test.');
        }

        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        $client->loginUser($admin);
        if ($campagne instanceof CampagneCollecte) {
            $client->getContainer()->get('request_stack');
            $sessionFactory = $client->getContainer()->get('session.factory');
            $session = $sessionFactory->createSession();
            $session->set('campagne_collecte', $campagne->getId());
            $session->save();
            $client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie($session->getName(), $session->getId()));
        }

        $client->request('GET', '/administration/sante-outils');
        self::assertResponseIsSuccessful();

        $html = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Service PDF — Gotenberg', $html);
        self::assertStringContainsString('Outils annexes', $html);
        self::assertStringContainsString('APIs externes', $html);
        self::assertStringContainsString('Relancer Gotenberg', $html);
    }
}
