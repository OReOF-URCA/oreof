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
    public function testExportComposanteLoadsFormationsDataTableAndFiltersByClassique(): void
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
        self::assertCount(1, $listeCrawler->filter('input#export-check-all'));

        $table = $listeCrawler->filter('table#export-dpe-' . $composante->getId());
        self::assertCount(1, $table);

        $viewAttr = $table->attr('data-pentiminax--ux-datatables--datatable-core-view-value')
            ?? $table->attr('data-pentiminax--ux-datatables--datatable-view-value');
        self::assertNotNull($viewAttr);

        /** @var array<string, mixed> $viewConfig */
        $viewConfig = json_decode($viewAttr, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($viewConfig);

        $filterNames = array_column($viewConfig['filters'] ?? [], 'name');
        self::assertContains('classique', $filterNames);
        self::assertContains('typeDiplome', $filterNames);
        self::assertContains('etatValidation', $filterNames);
        self::assertContains('formationParcours', $filterNames);

        $ajax = $viewConfig['ajax'] ?? [];
        self::assertIsArray($ajax);
        $ajaxUrl = (string)($ajax['url'] ?? '');
        self::assertNotSame('', $ajaxUrl);
        $baseQuery = is_array($ajax['data'] ?? null) ? $ajax['data'] : [];

        $client->request('GET', $ajaxUrl, array_merge($baseQuery, [
            'draw' => 1,
            'start' => 0,
            'length' => 50,
            'columns' => $viewConfig['columns'] ?? [],
            'order' => [
                ['column' => 1, 'dir' => 'asc', 'name' => 'typeDiplome'],
                ['column' => 2, 'dir' => 'asc', 'name' => 'typeFormation'],
                ['column' => 3, 'dir' => 'asc', 'name' => 'formation'],
                ['column' => 4, 'dir' => 'asc', 'name' => 'parcours'],
            ],
        ]));
        self::assertResponseIsSuccessful();

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertGreaterThan(0, (int)($payload['recordsTotal'] ?? 0));
        self::assertNotEmpty($payload['data'] ?? []);
        $firstRow = $payload['data'][0];
        self::assertStringContainsString('name="liste[]"', (string)($firstRow['select'] ?? ''));
        self::assertStringContainsString('Diplôme national', (string)($firstRow['typeFormation'] ?? ''));

        // Filtre classique = 1 (Diplômes nationaux)
        $client->request('GET', $ajaxUrl, array_merge($baseQuery, [
            'draw' => 2,
            'start' => 0,
            'length' => 50,
            'columns' => $viewConfig['columns'] ?? [],
            'filters' => ['classique' => '1'],
        ]));
        self::assertResponseIsSuccessful();
        $classiquePayload = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertGreaterThan(0, (int)($classiquePayload['recordsFiltered'] ?? 0));

        // Filtre classique = 0 (Formations d'établissement / non classiques)
        $client->request('GET', $ajaxUrl, array_merge($baseQuery, [
            'draw' => 3,
            'start' => 0,
            'length' => 50,
            'columns' => $viewConfig['columns'] ?? [],
            'filters' => ['classique' => '0'],
        ]));
        self::assertResponseIsSuccessful();
        $nonClassiquePayload = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, (int)($nonClassiquePayload['recordsFiltered'] ?? -1));

        // Recherche globale
        $client->request('GET', $ajaxUrl, array_merge($baseQuery, [
            'draw' => 4,
            'start' => 0,
            'length' => 50,
            'columns' => $viewConfig['columns'] ?? [],
            'search' => ['value' => 'Parcours de test', 'regex' => 'false'],
        ]));
        self::assertResponseIsSuccessful();
        $searchPayload = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertGreaterThan(0, (int)($searchPayload['recordsFiltered'] ?? 0));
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

        $emptyListe = $client->request('GET', '/export/liste');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Sélectionnez une composante', $emptyListe->text());
    }

    private function loginWithCampaign(KernelBrowser $client, User $user, CampagneCollecte $campagne): void
    {
        $client->loginUser($user);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());
    }
}
