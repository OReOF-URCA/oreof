<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Dev;

use App\Repository\EtablissementRepository;
use App\Service\Ai\LlmClient;
use App\Service\Api\OrebutApiService;
use App\Service\Api\RncpApiService;
use App\Service\Dev\SystemHealthService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SystemHealthServiceTest extends TestCase
{
    public function testCheckGotenbergReturnsOkWhenHealthEndpointReportsUp(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse((string)json_encode([
                'status' => 'up',
                'details' => [
                    'chromium' => ['status' => 'up'],
                    'libreoffice' => ['status' => 'up'],
                ],
            ]), ['http_code' => 200]),
        ]);

        $service = $this->createService($httpClient, gotenbergDsn: 'http://gotenberg:3000');
        $result = $service->checkGotenberg();

        self::assertSame(SystemHealthService::STATUS_OK, $result['status']);
        self::assertSame('Opérationnel (Chromium prêt)', $result['summary']);
        self::assertSame('http://gotenberg:3000/health', $result['endpoint']);
        self::assertNull($result['warning']);
    }

    private function createService(
        MockHttpClient $httpClient,
        string         $gotenbergDsn = '',
        string         $mercureUrl = '',
        string         $mailerDsn = 'null://null',
        string         $ldapHost = '',
        string         $restartCommand = '',
    ): SystemHealthService
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn('oreof_test');
        $connection->method('getDatabasePlatform')->willReturn($this->createStub(AbstractPlatform::class));
        $connection->method('fetchAllAssociative')->willReturn([
            ['queue_name' => 'async_export', 'cnt' => 2],
            ['queue_name' => 'failed', 'cnt' => 1],
        ]);

        $etabRepo = $this->createStub(EtablissementRepository::class);
        $etabRepo->method('findOneBy')->willReturn(null);

        $orebut = $this->createStub(OrebutApiService::class);
        $orebut->method('getApiUrl')->willReturn('https://orebut.example.test/api');
        $orebut->method('isConfigured')->willReturn(false);
        $orebut->method('testConnection')->willReturn(false);

        $rncp = $this->createStub(RncpApiService::class);
        $rncp->method('getConfiguration')->willReturn(['url' => 'https://rncp.example.test/api']);
        $rncp->method('isConfigured')->willReturn(false);

        $llm = new LlmClient($httpClient, $etabRepo);

        return new SystemHealthService(
            $httpClient,
            $connection,
            $etabRepo,
            $orebut,
            $rncp,
            $llm,
            dirname(__DIR__, 4),
            'test',
            $gotenbergDsn,
            $restartCommand,
            $mercureUrl,
            $mailerDsn,
            $ldapHost,
        );
    }

    public function testCheckGotenbergReturnsErrorOnHttpFailure(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse('Service Unavailable', ['http_code' => 503]),
        ]);

        $service = $this->createService($httpClient, gotenbergDsn: 'http://gotenberg:3000');
        $result = $service->checkGotenberg();

        self::assertSame(SystemHealthService::STATUS_ERROR, $result['status']);
        self::assertSame('Réponse HTTP 503', $result['summary']);
        self::assertNotNull($result['warning']);
    }

    public function testCollectDiagnosticsAggregatesToolsAndApis(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse((string)json_encode([
                'status' => 'up',
                'details' => ['chromium' => ['status' => 'up'], 'libreoffice' => ['status' => 'up']],
            ]), ['http_code' => 200]),
            new MockResponse('{}', ['http_code' => 200]),
            new MockResponse('{}', ['http_code' => 200]),
        ]);

        $service = $this->createService(
            $httpClient,
            gotenbergDsn: 'http://gotenberg:3000',
            mercureUrl: 'https://mercure.univ-reims.fr/.well-known/mercure',
            mailerDsn: 'null://null',
            ldapHost: '',
        );

        $diag = $service->collectDiagnostics();

        self::assertSame(SystemHealthService::STATUS_OK, $diag['gotenberg']['status']);
        self::assertCount(7, $diag['tools']);
        self::assertCount(4, $diag['apis']);
        self::assertSame(1, $diag['summary']['failedMessages']);
        self::assertGreaterThanOrEqual(2, $diag['summary']['ok']);
    }
}
