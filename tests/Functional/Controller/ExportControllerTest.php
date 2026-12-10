<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ExportControllerTest extends WebTestCase
{
    public function testExportComposanteLoadsFormationsTurboFrameCleanly(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);
        $composante = $em->getRepository(Composante::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($campagne);
        self::assertNotNull($composante);

        $this->loginWithCampaign($client, $admin, $campagne);

        $crawler = $client->request('GET', '/export/composante/' . $composante->getId());
        self::assertResponseIsSuccessful();

        $frame = $crawler->filter('turbo-frame#export_formations_frame');
        self::assertCount(1, $frame);

        $expectedSrc = '/export/liste?composante=' . $composante->getId();
        self::assertSame($expectedSrc, $frame->attr('src'));

        $listeCrawler = $client->request('GET', $expectedSrc);
        self::assertResponseIsSuccessful();

        $listeFrame = $listeCrawler->filter('turbo-frame#export_formations_frame');
        self::assertCount(1, $listeFrame);
        self::assertStringContainsString('export', $listeFrame->text());
        self::assertGreaterThan(0, $listeCrawler->filter('input[name="liste[]"]')->count());
    }

    private function loginWithCampaign(KernelBrowser $client, User $user, CampagneCollecte $campagne): void
    {
        $client->loginUser($user);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());
    }

    public function testGlobalExportIndexDoesNotSetFrameSrc(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($campagne);

        $this->loginWithCampaign($client, $admin, $campagne);

        $crawler = $client->request('GET', '/export/');
        self::assertResponseIsSuccessful();

        $frame = $crawler->filter('turbo-frame#export_formations_frame');
        self::assertCount(1, $frame);
        self::assertNull($frame->attr('src'));
    }
}
