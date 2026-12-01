<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\ExportV2Modele;
use App\Entity\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ExportV2ControllerTest extends WebTestCase
{
    public function testGlobalIndexPreviewScopeOptionsAndDownloadWorkForAdmin(): void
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

        // Global index displays compact selector + 2 separate filter cards + preview frame
        $crawler = $client->request('GET', '/export/v2');
        self::assertResponseIsSuccessful();
        $indexHtml = (string)$client->getResponse()->getContent();
        self::assertCount(1, $crawler->filter('turbo-frame#export_v2_preview_frame'));
        self::assertStringContainsString('1. Périmètre (Composantes, Formations &amp; Parcours)', $indexHtml);
        self::assertStringContainsString('2. Filtres complémentaires', $indexHtml);
        self::assertStringContainsString('Constructeur', $indexHtml);

        // Scope options JSON endpoint returns formations & parcours
        $client->request('GET', '/export/v2/scope-options', [
            'composanteScope' => 'selected',
            'composantes' => [$composante->getId()],
        ]);
        self::assertResponseIsSuccessful();
        $scopePayload = json_decode((string)$client->getResponse()->getContent(), true);
        self::assertIsArray($scopePayload);
        self::assertArrayHasKey('formations', $scopePayload);
        self::assertArrayHasKey('parcours', $scopePayload);

        // Preview with custom entity columns + selected composante
        $client->request('GET', '/export/v2/preview', [
            'preset' => 'custom',
            'composanteScope' => 'selected',
            'composantes' => [$composante->getId()],
            'columns' => ['resp_mention_nom', 'parcours_code_apogee', 'id_parcours'],
        ]);
        self::assertResponseIsSuccessful();
        $previewHtml = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('export_v2_preview_frame', $previewHtml);
        self::assertStringContainsString('Resp. mention', $previewHtml);
        self::assertStringContainsString('Code Apogée Parcours', $previewHtml);
        self::assertStringContainsString('ID Parcours', $previewHtml);

        // Detail dataset preview
        $client->request('GET', '/export/v2/preview', [
            'preset' => 'fiches_matieres',
            'composanteScope' => 'all',
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Fiches EC / matières', (string)$client->getResponse()->getContent());

        // Download xlsx and verify valid workbook (with selectedDpeIds if available)
        $sampleDpe = $em->getRepository(DpeParcours::class)->findOneBy(['campagneCollecte' => $campagne]);
        $downloadParams = [
            'preset' => 'custom',
            'composanteScope' => 'all',
            'columns' => ['formation_sigle', 'dpe_validation'],
        ];
        if ($sampleDpe instanceof DpeParcours) {
            $downloadParams['selectedDpeIds'] = [$sampleDpe->getId()];
        }

        ob_start();
        $client->request('GET', '/export/v2/download', $downloadParams);
        $binary = (string)ob_get_clean();
        if ($binary === '') {
            $binary = (string)$client->getInternalResponse()->getContent();
        }

        self::assertResponseIsSuccessful();
        self::assertNotSame('', $binary);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $client->getResponse()->headers->get('Content-Type'),
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'export_v2_func_');
        self::assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $binary);

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            self::assertNotNull($spreadsheet->getSheetByName('À propos'));
            $sheetRows = $spreadsheet->getSheet(0)->toArray();
            $headers = $sheetRows[3] ?? [];
            self::assertSame('Composante', $headers[0] ?? null);
            self::assertSame('Type de diplôme', $headers[1] ?? null);
            self::assertSame('Mention', $headers[2] ?? null);
            self::assertSame('Parcours', $headers[3] ?? null);
            self::assertSame('Sigle Formation', $headers[6] ?? null);
            self::assertSame('État validation', $headers[7] ?? null);
            if ($sampleDpe instanceof DpeParcours) {
                // Header rows (rows 0..3) + 1 selected row
                self::assertCount(5, $sheetRows);
            }
        } finally {
            @unlink($tmpFile);
        }
    }

    private function loginWithCampaign(KernelBrowser $client, User $user, CampagneCollecte $campagne): void
    {
        $client->loginUser($user);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());
    }

    public function testBuilderCreatePreviewAndDeleteCustomModele(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($campagne);

        $this->loginWithCampaign($client, $admin, $campagne);

        $crawler = $client->request('GET', '/export/v2/constructeur');
        self::assertResponseIsSuccessful();
        $builderHtml = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Entité Formation', $builderHtml);
        self::assertStringContainsString('Entité Parcours', $builderHtml);
        self::assertStringContainsString('Entité DpeParcours', $builderHtml);

        $csrfToken = $crawler->filter('form[action="/export/v2/constructeur/save"] input[name="_token"]')->attr('value');
        self::assertNotNull($csrfToken);

        $modeleName = 'Modele Test Functional ' . uniqid();
        $client->request('POST', '/export/v2/constructeur/save', [
            '_token' => $csrfToken,
            'libelle' => $modeleName,
            'description' => 'Description test',
            'partage' => '1',
            'columns' => ['formation_rncp', 'parcours_stage', 'id_parcours'],
        ]);
        self::assertResponseRedirects();

        $savedModele = $em->getRepository(ExportV2Modele::class)->findOneBy(['libelle' => $modeleName]);
        self::assertInstanceOf(ExportV2Modele::class, $savedModele);
        self::assertSame(['formation_rncp', 'parcours_stage', 'id_parcours'], $savedModele->getColumnKeys());

        // Preview using saved modele
        $client->request('GET', '/export/v2/preview', [
            'preset' => 'modele_' . $savedModele->getId(),
            'composanteScope' => 'all',
        ]);
        self::assertResponseIsSuccessful();
        $previewHtml = (string)$client->getResponse()->getContent();
        self::assertStringContainsString($modeleName, $previewHtml);
        self::assertStringContainsString('RNCP', $previewHtml);
        self::assertStringContainsString('Stage', $previewHtml);

        // Delete saved modele from builder
        $builderCrawler = $client->request('GET', '/export/v2/constructeur');
        self::assertResponseIsSuccessful();
        $deleteAction = '/export/v2/modele/' . $savedModele->getId() . '/delete';
        $deleteToken = $builderCrawler->filter(sprintf('form[action="%s"] input[name="_token"]', $deleteAction))->attr('value');
        self::assertNotNull($deleteToken);

        $client->request('POST', $deleteAction, ['_token' => $deleteToken]);
        self::assertResponseRedirects('/export/v2/constructeur');

        $em->clear();
        self::assertNull($em->getRepository(ExportV2Modele::class)->find($savedModele->getId()));
    }

    public function testComposanteRouteAndBuilderLockScope(): void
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

        $client->request('GET', '/export/v2/composante/' . $composante->getId());
        self::assertResponseIsSuccessful();
        $html = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Verrouillé sur la composante', $html);

        $client->request('GET', '/export/v2/composante/' . $composante->getId() . '/constructeur');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/export/v2/preview', [
            'composante' => $composante->getId(),
            'preset' => 'regime',
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string)$composante->getLibelle(), (string)$client->getResponse()->getContent());
    }

    public function testUnauthorizedUserIsDenied(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $composante = $em->getRepository(Composante::class)->findOneBy([]);
        self::assertNotNull($composante);

        $user = $em->getRepository(User::class)->findOneBy(['username' => 'user-export-v2-test']);
        if ($user === null) {
            $user = (new User())
                ->setUsername('user-export-v2-test')
                ->setEmail('user-export-v2@oreof.invalid')
                ->setRoles(['ROLE_USER']);
            $user->setNom('Export');
            $user->setPrenom('V2');
            $em->persist($user);
            $em->flush();
        }

        $client->loginUser($user);

        $client->request('GET', '/export/v2');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/composante/' . $composante->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/constructeur');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/composante/' . $composante->getId() . '/constructeur');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/scope-options');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/preview');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/export/v2/download');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAllPresetsAndDetailDatasetsRenderPreviewWithoutErrors(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($campagne);

        $this->loginWithCampaign($client, $admin, $campagne);

        $presets = [
            'synthese',
            'cfvu',
            'seip',
            'regime',
            'responsables',
            'semestres_ouverts',
            'volume_horaire',
            'carif',
            'complet',
            'custom',
            'cap',
            'fiabilisation',
            'ec',
            'fiches_matieres',
        ];

        foreach ($presets as $preset) {
            $client->request('GET', '/export/v2/preview', [
                'preset' => $preset,
                'composanteScope' => 'all',
            ]);
            self::assertResponseIsSuccessful('Preset failed: ' . $preset);
            self::assertStringContainsString('export_v2_preview_frame', (string)$client->getResponse()->getContent());
        }
    }
}
