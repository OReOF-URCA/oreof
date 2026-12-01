<?php

declare(strict_types=1);

namespace App\Service\Dev;

use App\Entity\Etablissement;
use App\Repository\EtablissementRepository;
use App\Service\Ai\LlmClient;
use App\Service\Api\OrebutApiService;
use App\Service\Api\RncpApiService;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SystemHealthService
{
    public const STATUS_OK = 'ok';
    public const STATUS_WARNING = 'warning';
    public const STATUS_ERROR = 'error';

    public function __construct(
        private readonly HttpClientInterface     $httpClient,
        private readonly Connection              $connection,
        private readonly EtablissementRepository $etablissementRepository,
        private readonly OrebutApiService        $orebutApiService,
        private readonly RncpApiService          $rncpApiService,
        private readonly LlmClient               $llmClient,
        #[Autowire('%kernel.project_dir%')]
        private readonly string                  $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string                  $environment,
        #[Autowire('%env(default::GOTENBERG_DSN)%')]
        private readonly ?string                 $gotenbergDsn = null,
        #[Autowire('%env(default::GOTENBERG_RESTART_COMMAND)%')]
        private readonly ?string                 $gotenbergRestartCommand = null,
        #[Autowire('%env(default::MERCURE_URL)%')]
        private readonly ?string                 $mercureUrl = null,
        #[Autowire('%env(default::MAILER_DSN)%')]
        private readonly ?string                 $mailerDsn = null,
        #[Autowire('%env(default::LDAP_HOST)%')]
        private readonly ?string                 $ldapHost = null,
    )
    {
    }

    /**
     * @return array{
     *     gotenberg: array<string, mixed>,
     *     tools: list<array<string, mixed>>,
     *     apis: list<array<string, mixed>>,
     *     messengerQueues: list<array{queue: string, count: int}>,
     *     environment: array<string, mixed>,
     *     summary: array{ok: int, warning: int, error: int, failedMessages: int}
     * }
     */
    public function collectDiagnostics(): array
    {
        $etablissement = $this->etablissementRepository->findOneBy([]);

        $gotenberg = $this->checkGotenberg();
        $messenger = $this->checkMessenger();

        $tools = [
            $gotenberg,
            $this->checkDatabase(),
            $messenger['service'],
            $this->checkMercure(),
            $this->checkMailer(),
            $this->checkLdap(),
            $this->checkPythonWorker(),
        ];

        $apis = [
            $this->checkOrebutApi($etablissement),
            $this->checkRncpApi($etablissement),
            $this->checkRomeApi($etablissement),
            $this->checkAiApi(),
        ];

        $all = array_merge($tools, $apis);
        $summary = [
            'ok' => 0,
            'warning' => 0,
            'error' => 0,
            'failedMessages' => $messenger['failedCount'],
        ];

        foreach ($all as $item) {
            $status = $item['status'] ?? self::STATUS_ERROR;
            if (isset($summary[$status])) {
                ++$summary[$status];
            }
        }

        return [
            'gotenberg' => $gotenberg,
            'tools' => $tools,
            'apis' => $apis,
            'messengerQueues' => $messenger['queues'],
            'environment' => $this->getEnvironmentInfo(),
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function checkGotenberg(): array
    {
        $dsn = trim((string)$this->gotenbergDsn);
        $restartInfo = $this->getGotenbergRestartInfo();

        if ($dsn === '') {
            return [
                'key' => 'gotenberg',
                'name' => 'Gotenberg (PDF)',
                'status' => self::STATUS_ERROR,
                'summary' => 'GOTENBERG_DSN non configuré',
                'latencyMs' => null,
                'endpoint' => '—',
                'details' => [
                    'Statut' => 'Non configuré',
                    'Redémarrage' => $restartInfo['modeLabel'],
                ],
                'warning' => 'La variable GOTENBERG_DSN est vide : aucune génération PDF n’est possible.',
                'restart' => $restartInfo,
            ];
        }

        $healthUrl = rtrim($dsn, '/') . '/health';
        $start = microtime(true);

        try {
            $response = $this->httpClient->request('GET', $healthUrl, [
                'timeout' => 4,
            ]);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $statusCode = $response->getStatusCode();

            if ($statusCode !== 200) {
                return [
                    'key' => 'gotenberg',
                    'name' => 'Gotenberg (PDF)',
                    'status' => self::STATUS_ERROR,
                    'summary' => sprintf('Réponse HTTP %d', $statusCode),
                    'latencyMs' => $latencyMs,
                    'endpoint' => $healthUrl,
                    'details' => [
                        'DSN' => $dsn,
                        'Code HTTP' => (string)$statusCode,
                        'Redémarrage' => $restartInfo['modeLabel'],
                    ],
                    'warning' => 'Gotenberg répond avec une erreur HTTP. Un redémarrage du conteneur Gotenberg est recommandé.',
                    'restart' => $restartInfo,
                ];
            }

            $payload = $response->toArray(false);
            $globalStatus = strtolower((string)($payload['status'] ?? 'up'));
            $chromiumStatus = (string)($payload['details']['chromium']['status'] ?? 'inconnu');
            $libreofficeStatus = (string)($payload['details']['libreoffice']['status'] ?? 'inconnu');

            $isUp = $globalStatus === 'up' && $chromiumStatus !== 'down';

            return [
                'key' => 'gotenberg',
                'name' => 'Gotenberg (PDF)',
                'status' => $isUp ? self::STATUS_OK : self::STATUS_WARNING,
                'summary' => $isUp ? 'Opérationnel (Chromium prêt)' : sprintf('État dégradé (%s)', $globalStatus),
                'latencyMs' => $latencyMs,
                'endpoint' => $healthUrl,
                'details' => [
                    'DSN' => $dsn,
                    'Statut global' => strtoupper($globalStatus),
                    'Chromium' => strtoupper($chromiumStatus),
                    'LibreOffice' => strtoupper($libreofficeStatus),
                    'Redémarrage' => $restartInfo['modeLabel'],
                ],
                'warning' => $isUp ? null : 'Un sous-module Gotenberg (Chromium/LibreOffice) est dégradé.',
                'restart' => $restartInfo,
            ];
        } catch (\Throwable $e) {
            $latencyMs = (int)round((microtime(true) - $start) * 1000);

            return [
                'key' => 'gotenberg',
                'name' => 'Gotenberg (PDF)',
                'status' => self::STATUS_ERROR,
                'summary' => 'Injoignable',
                'latencyMs' => $latencyMs,
                'endpoint' => $healthUrl,
                'details' => [
                    'DSN' => $dsn,
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                    'Redémarrage' => $restartInfo['modeLabel'],
                ],
                'warning' => 'Impossible de joindre Gotenberg : les exports PDF (maquettes, plaquettes, synthèses) échoueront ou retourneront une erreur 503.',
                'restart' => $restartInfo,
            ];
        }
    }

    /**
     * @return array{canRestart: bool, mode: string, modeLabel: string, hint: string}
     */
    public function getGotenbergRestartInfo(): array
    {
        $configured = trim((string)$this->gotenbergRestartCommand);
        if ($configured !== '') {
            return [
                'canRestart' => true,
                'mode' => 'command',
                'modeLabel' => 'Commande configurée (GOTENBERG_RESTART_COMMAND)',
                'hint' => 'Utilise la commande configurée dans GOTENBERG_RESTART_COMMAND.',
            ];
        }

        $dockerBin = $this->findDockerBinary();
        $socketWritable = file_exists('/var/run/docker.sock') && is_writable('/var/run/docker.sock');

        if ($dockerBin !== null && $socketWritable) {
            return [
                'canRestart' => true,
                'mode' => 'docker',
                'modeLabel' => 'Docker CLI + socket disponible',
                'hint' => 'Redémarrage direct du conteneur Gotenberg via Docker.',
            ];
        }

        return [
            'canRestart' => false,
            'mode' => 'manual',
            'modeLabel' => 'Manuel (conteneur web isolé)',
            'hint' => 'Le conteneur PHP n’a pas accès au daemon Docker (pas de socket /var/run/docker.sock ni de GOTENBERG_RESTART_COMMAND).',
        ];
    }

    private function findDockerBinary(): ?string
    {
        foreach (['/usr/bin/docker', '/usr/local/bin/docker'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function shortenMessage(string $message, int $limit = 160): string
    {
        $clean = trim((string)preg_replace('/\s+/', ' ', $message));
        if (mb_strlen($clean) <= $limit) {
            return $clean;
        }

        return mb_substr($clean, 0, $limit - 1) . '…';
    }

    /**
     * @return array{service: array<string, mixed>, queues: list<array{queue: string, count: int}>, failedCount: int}
     */
    private function checkMessenger(): array
    {
        $start = microtime(true);
        $queues = [];
        $failedCount = 0;
        $totalPending = 0;

        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT queue_name, COUNT(*) AS cnt FROM messenger_messages GROUP BY queue_name ORDER BY queue_name ASC'
            );
            $latencyMs = (int)round((microtime(true) - $start) * 1000);

            foreach ($rows as $row) {
                $queue = (string)($row['queue_name'] ?? 'default');
                $count = (int)($row['cnt'] ?? 0);
                $queues[] = ['queue' => $queue, 'count' => $count];
                if ($queue === 'failed') {
                    $failedCount = $count;
                } else {
                    $totalPending += $count;
                }
            }

            $hasWarning = $failedCount > 0;

            return [
                'queues' => $queues,
                'failedCount' => $failedCount,
                'service' => [
                    'key' => 'messenger',
                    'name' => 'Files Messenger',
                    'status' => $hasWarning ? self::STATUS_WARNING : self::STATUS_OK,
                    'summary' => $hasWarning
                        ? sprintf('%d message(s) en échec', $failedCount)
                        : ($totalPending > 0 ? sprintf('%d message(s) en attente', $totalPending) : 'Aucune file bloquée'),
                    'latencyMs' => $latencyMs,
                    'endpoint' => 'doctrine://default',
                    'details' => [
                        'En attente' => (string)$totalPending,
                        'En échec (failed)' => (string)$failedCount,
                    ],
                    'warning' => $hasWarning
                        ? sprintf('%d message(s) dans la file `failed`. Vérifiez les workers (`php bin/console messenger:failed:show`).', $failedCount)
                        : null,
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'queues' => [],
                'failedCount' => 0,
                'service' => [
                    'key' => 'messenger',
                    'name' => 'Files Messenger',
                    'status' => self::STATUS_WARNING,
                    'summary' => 'Table messenger_messages inaccessible',
                    'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                    'endpoint' => 'doctrine://default',
                    'details' => [
                        'Erreur' => $this->shortenMessage($e->getMessage()),
                    ],
                    'warning' => 'Impossible de lire les compteurs de files Messenger.',
                ],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        $start = microtime(true);
        try {
            $this->connection->executeQuery('SELECT 1')->fetchOne();
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $dbName = (string)($this->connection->getDatabase() ?? 'inconnue');
            $platform = $this->connection->getDatabasePlatform()::class;
            $shortPlatform = substr($platform, (strrpos($platform, '\\') ?: -1) + 1);

            return [
                'key' => 'database',
                'name' => 'Base de données (Doctrine)',
                'status' => self::STATUS_OK,
                'summary' => 'Connectée',
                'latencyMs' => $latencyMs,
                'endpoint' => $dbName,
                'details' => [
                    'Base' => $dbName,
                    'Plateforme' => $shortPlatform,
                ],
                'warning' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'database',
                'name' => 'Base de données (Doctrine)',
                'status' => self::STATUS_ERROR,
                'summary' => 'Erreur de connexion',
                'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                'endpoint' => '—',
                'details' => [
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                ],
                'warning' => 'La connexion Doctrine a échoué.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkMercure(): array
    {
        $url = trim((string)$this->mercureUrl);
        if ($url === '' || str_contains($url, 'example.com')) {
            return [
                'key' => 'mercure',
                'name' => 'Hub Mercure (Temps réel)',
                'status' => self::STATUS_WARNING,
                'summary' => 'Non configuré (valeur par défaut)',
                'latencyMs' => null,
                'endpoint' => $url !== '' ? $url : '—',
                'details' => [
                    'MERCURE_URL' => $url !== '' ? $url : 'vide',
                ],
                'warning' => 'MERCURE_URL pointe encore vers l’URL d’exemple ou est vide.',
            ];
        }

        $start = microtime(true);
        try {
            $response = $this->httpClient->request('GET', $url, ['timeout' => 3]);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $code = $response->getStatusCode();

            return [
                'key' => 'mercure',
                'name' => 'Hub Mercure (Temps réel)',
                'status' => self::STATUS_OK,
                'summary' => sprintf('Joignable (HTTP %d)', $code),
                'latencyMs' => $latencyMs,
                'endpoint' => $url,
                'details' => [
                    'MERCURE_URL' => $url,
                    'Code HTTP' => (string)$code,
                ],
                'warning' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'mercure',
                'name' => 'Hub Mercure (Temps réel)',
                'status' => self::STATUS_ERROR,
                'summary' => 'Injoignable',
                'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                'endpoint' => $url,
                'details' => [
                    'MERCURE_URL' => $url,
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                ],
                'warning' => 'Le hub Mercure ne répond pas.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkMailer(): array
    {
        $dsn = trim((string)$this->mailerDsn);
        if ($dsn === '' || str_starts_with($dsn, 'null://')) {
            return [
                'key' => 'mailer',
                'name' => 'Serveur Mail (SMTP)',
                'status' => self::STATUS_WARNING,
                'summary' => 'Désactivé (null://null)',
                'latencyMs' => null,
                'endpoint' => $dsn !== '' ? $this->maskDsn($dsn) : '—',
                'details' => [
                    'DSN' => $dsn !== '' ? $this->maskDsn($dsn) : 'non défini',
                ],
                'warning' => 'Les emails ne sont pas expédiés tant que MAILER_DSN vaut null://null.',
            ];
        }

        $parsed = parse_url($dsn);
        $host = $parsed['host'] ?? null;
        $scheme = strtolower((string)($parsed['scheme'] ?? 'smtp'));
        $port = $parsed['port'] ?? ($scheme === 'smtps' ? 465 : 25);

        if ($host === null) {
            return [
                'key' => 'mailer',
                'name' => 'Serveur Mail (SMTP)',
                'status' => self::STATUS_OK,
                'summary' => sprintf('Transport %s configuré', $scheme),
                'latencyMs' => null,
                'endpoint' => $this->maskDsn($dsn),
                'details' => [
                    'DSN' => $this->maskDsn($dsn),
                ],
                'warning' => null,
            ];
        }

        $probe = $this->probeTcpPort($host, (int)$port);

        return [
            'key' => 'mailer',
            'name' => 'Serveur Mail (SMTP)',
            'status' => $probe['reachable'] ? self::STATUS_OK : self::STATUS_ERROR,
            'summary' => $probe['reachable'] ? 'Port SMTP joignable' : 'Port SMTP inaccessible',
            'latencyMs' => $probe['latencyMs'],
            'endpoint' => sprintf('%s:%d', $host, $port),
            'details' => [
                'DSN' => $this->maskDsn($dsn),
                'Cible' => sprintf('%s:%d', $host, $port),
                'Diagnostic' => $probe['error'] ?? 'Connexion TCP OK',
            ],
            'warning' => $probe['reachable'] ? null : 'Impossible d’ouvrir une connexion TCP vers le serveur SMTP.',
        ];
    }

    private function maskDsn(string $dsn): string
    {
        return (string)preg_replace('#(://[^:/@]+:)[^@]+@#', '$1***@', $dsn);
    }

    /**
     * @return array{reachable: bool, latencyMs: int, error: ?string}
     */
    private function probeTcpPort(string $host, int $port): array
    {
        $start = microtime(true);
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, 2.5);
        $latencyMs = (int)round((microtime(true) - $start) * 1000);

        if ($socket === false) {
            return [
                'reachable' => false,
                'latencyMs' => $latencyMs,
                'error' => $errstr !== '' ? sprintf('%s (%d)', $errstr, $errno) : sprintf('Erreur socket #%d', $errno),
            ];
        }

        fclose($socket);

        return [
            'reachable' => true,
            'latencyMs' => $latencyMs,
            'error' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkLdap(): array
    {
        $hostConfig = trim((string)$this->ldapHost);
        if ($hostConfig === '' || str_contains($hostConfig, 'adresse-ldap.fr')) {
            return [
                'key' => 'ldap',
                'name' => 'Annuaire LDAP',
                'status' => self::STATUS_WARNING,
                'summary' => 'Non configuré (valeur par défaut)',
                'latencyMs' => null,
                'endpoint' => $hostConfig !== '' ? $hostConfig : '—',
                'details' => [
                    'LDAP_HOST' => $hostConfig !== '' ? $hostConfig : 'vide',
                ],
                'warning' => 'LDAP_HOST pointe encore vers la valeur factice par défaut.',
            ];
        }

        $parsed = parse_url(str_contains($hostConfig, '://') ? $hostConfig : 'ldap://' . $hostConfig);
        $host = $parsed['host'] ?? $hostConfig;
        $scheme = strtolower((string)($parsed['scheme'] ?? 'ldap'));
        $port = $parsed['port'] ?? ($scheme === 'ldaps' ? 636 : 389);

        $probe = $this->probeTcpPort($host, (int)$port);

        return [
            'key' => 'ldap',
            'name' => 'Annuaire LDAP',
            'status' => $probe['reachable'] ? self::STATUS_OK : self::STATUS_ERROR,
            'summary' => $probe['reachable'] ? 'Annuaire joignable' : 'Annuaire injoignable',
            'latencyMs' => $probe['latencyMs'],
            'endpoint' => sprintf('%s:%d', $host, $port),
            'details' => [
                'LDAP_HOST' => $hostConfig,
                'Extension PHP ldap' => extension_loaded('ldap') ? 'Activée' : 'Absente',
                'Diagnostic' => $probe['error'] ?? 'Connexion TCP OK',
            ],
            'warning' => $probe['reachable'] ? null : 'Le serveur LDAP ne répond pas sur le port configuré.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkPythonWorker(): array
    {
        $pythonBin = $this->projectDir . '/python_worker/venv/bin/python3';
        $workerDir = $this->projectDir . '/python_worker';

        $dirExists = is_dir($workerDir);
        $binExists = is_file($pythonBin);
        $binExec = $binExists && is_executable($pythonBin);

        $status = $binExec ? self::STATUS_OK : self::STATUS_WARNING;

        return [
            'key' => 'python_worker',
            'name' => 'Worker Python (venv)',
            'status' => $status,
            'summary' => $binExec ? 'Binaire prêt' : 'Venv Python absent ou non exécutable',
            'latencyMs' => null,
            'endpoint' => 'python_worker/venv/bin/python3',
            'details' => [
                'Dossier python_worker' => $dirExists ? 'Présent' : 'Absent',
                'Exécutable venv' => $binExec ? 'Exécutable' : ($binExists ? 'Non exécutable' : 'Absent'),
            ],
            'warning' => $binExec ? null : 'Le virtualenv Python n’est pas installé sur ce serveur (requis uniquement pour les tâches PythonJobLauncher).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkOrebutApi(?Etablissement $etablissement): array
    {
        $url = $this->orebutApiService->getApiUrl($etablissement);
        $configured = $etablissement !== null && $this->orebutApiService->isConfigured($etablissement);

        $start = microtime(true);
        $connected = $this->orebutApiService->testConnection($etablissement);
        $latencyMs = (int)round((microtime(true) - $start) * 1000);

        return [
            'key' => 'orebut',
            'name' => 'API ORéBUT',
            'status' => $connected ? self::STATUS_OK : ($configured ? self::STATUS_ERROR : self::STATUS_WARNING),
            'summary' => $connected ? 'Connectée' : ($configured ? 'Échec de connexion' : 'Non configurée (URL par défaut injoignable)'),
            'latencyMs' => $latencyMs,
            'endpoint' => $url,
            'details' => [
                'URL' => $url,
                'Config Établissement' => $configured ? 'Oui' : 'Par défaut',
            ],
            'warning' => $connected ? null : 'Impossible de joindre l’API ORéBUT pour la synchronisation B.U.T.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkRncpApi(?Etablissement $etablissement): array
    {
        $config = $this->rncpApiService->getConfiguration($etablissement);
        $configured = $this->rncpApiService->isConfigured($etablissement);
        $url = $config['url'] ?? 'https://api.apprentissage.beta.gouv.fr/api';

        $start = microtime(true);
        try {
            $response = $this->httpClient->request('GET', $url, ['timeout' => 4]);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $code = $response->getStatusCode();

            return [
                'key' => 'rncp',
                'name' => 'API RNCP / Apprentissage',
                'status' => $configured ? self::STATUS_OK : self::STATUS_WARNING,
                'summary' => $configured
                    ? sprintf('Configurée et joignable (HTTP %d)', $code)
                    : 'Clé API manquante (mode dégradé)',
                'latencyMs' => $latencyMs,
                'endpoint' => $url,
                'details' => [
                    'URL' => $url,
                    'Clé API' => $configured ? 'Renseignée' : 'Absente',
                    'Code HTTP' => (string)$code,
                ],
                'warning' => $configured ? null : 'Aucune clé API RNCP configurée sur l’établissement : seule la validation syntaxique est active.',
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'rncp',
                'name' => 'API RNCP / Apprentissage',
                'status' => $configured ? self::STATUS_ERROR : self::STATUS_WARNING,
                'summary' => $configured ? 'Injoignable' : 'Non configurée / injoignable',
                'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                'endpoint' => $url,
                'details' => [
                    'URL' => $url,
                    'Clé API' => $configured ? 'Renseignée' : 'Absente',
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                ],
                'warning' => 'L’API RNCP (api.apprentissage.beta.gouv.fr) ne répond pas.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkRomeApi(?Etablissement $etablissement): array
    {
        $config = $etablissement?->getRomeApiConfiguration();
        if ($config === null) {
            return [
                'key' => 'rome',
                'name' => 'API ROME 4.0 (France Travail)',
                'status' => self::STATUS_WARNING,
                'summary' => 'Non configurée (repli référentiel local)',
                'latencyMs' => null,
                'endpoint' => '—',
                'details' => [
                    'Source' => 'Référentiel local',
                ],
                'warning' => 'Aucune configuration ROME au niveau de l’établissement : repli actif sur le référentiel local.',
            ];
        }

        $url = rtrim((string)($config['url'] ?? 'https://api.francetravail.io/partenaire/rome-fiches-metiers/v1'), '/');
        $start = microtime(true);

        try {
            $response = $this->httpClient->request('GET', $url, ['timeout' => 4]);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $code = $response->getStatusCode();

            return [
                'key' => 'rome',
                'name' => 'API ROME 4.0 (France Travail)',
                'status' => $code < 500 ? self::STATUS_OK : self::STATUS_ERROR,
                'summary' => sprintf('Endpoint joignable (HTTP %d)', $code),
                'latencyMs' => $latencyMs,
                'endpoint' => $url,
                'details' => [
                    'URL' => $url,
                    'Identifiant / Clé' => !empty($config['apiKey']) ? 'Configurée' : 'Absente',
                ],
                'warning' => $code < 500 ? null : 'L’API France Travail ROME retourne une erreur serveur.',
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'rome',
                'name' => 'API ROME 4.0 (France Travail)',
                'status' => self::STATUS_ERROR,
                'summary' => 'Injoignable',
                'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                'endpoint' => $url,
                'details' => [
                    'URL' => $url,
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                ],
                'warning' => 'Impossible de joindre l’API ROME 4.0.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkAiApi(): array
    {
        $config = $this->llmClient->resolveConfig();
        if (!$this->llmClient->isConfigured() || $config['url'] === null) {
            return [
                'key' => 'ai',
                'name' => 'API IA / LLM (Synthèse & Cohérence)',
                'status' => self::STATUS_WARNING,
                'summary' => 'Non configurée (mode déterministe)',
                'latencyMs' => null,
                'endpoint' => $config['url'] ?? '—',
                'details' => [
                    'Source' => $config['source'],
                    'Modèle' => $config['model'] ?? '—',
                ],
                'warning' => 'API IA non configurée : la synthèse et l’audit utilisent les règles déterministes locales.',
            ];
        }

        $modelsUrl = str_ends_with($config['url'], '/chat/completions')
            ? substr($config['url'], 0, -strlen('/chat/completions')) . '/models'
            : $config['url'];

        $headers = ['Accept' => 'application/json'];
        if ($config['apiKey'] !== null) {
            $headers['Authorization'] = 'Bearer ' . $config['apiKey'];
        }

        $start = microtime(true);
        try {
            $response = $this->httpClient->request('GET', $modelsUrl, [
                'headers' => $headers,
                'timeout' => 4,
            ]);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            $code = $response->getStatusCode();

            return [
                'key' => 'ai',
                'name' => 'API IA / LLM (Synthèse & Cohérence)',
                'status' => $code < 400 ? self::STATUS_OK : self::STATUS_WARNING,
                'summary' => $code < 400
                    ? sprintf('Joignable (HTTP %d)', $code)
                    : sprintf('Réponse HTTP %d sur /models', $code),
                'latencyMs' => $latencyMs,
                'endpoint' => $config['url'],
                'details' => [
                    'Source' => $config['source'],
                    'Modèle' => (string)$config['model'],
                    'Code HTTP' => (string)$code,
                ],
                'warning' => $code < 400 ? null : 'L’API IA a répondu avec un statut d’erreur sur la sonde /models.',
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'ai',
                'name' => 'API IA / LLM (Synthèse & Cohérence)',
                'status' => self::STATUS_ERROR,
                'summary' => 'Injoignable',
                'latencyMs' => (int)round((microtime(true) - $start) * 1000),
                'endpoint' => $config['url'],
                'details' => [
                    'Source' => $config['source'],
                    'Modèle' => (string)$config['model'],
                    'Erreur' => $this->shortenMessage($e->getMessage()),
                ],
                'warning' => 'Impossible de joindre le fournisseur IA configuré.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getEnvironmentInfo(): array
    {
        return [
            'phpVersion' => PHP_VERSION,
            'symfonyEnv' => $this->environment,
            'memoryLimit' => (string)ini_get('memory_limit'),
            'maxExecutionTime' => (string)ini_get('max_execution_time'),
            'extensions' => [
                'pdo_mysql' => extension_loaded('pdo_mysql'),
                'intl' => extension_loaded('intl'),
                'zip' => extension_loaded('zip'),
                'ldap' => extension_loaded('ldap'),
                'curl' => extension_loaded('curl'),
            ],
            'writableLogs' => is_writable($this->projectDir . '/var/log'),
            'writableCache' => is_writable($this->projectDir . '/var/cache'),
        ];
    }

    /**
     * @return array{success: bool, message: string, output: ?string}
     */
    public function restartGotenberg(): array
    {
        $configured = trim((string)$this->gotenbergRestartCommand);
        if ($configured !== '') {
            $process = Process::fromShellCommandline($configured);
            $process->setTimeout(30);
            $process->run();

            $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
            if (!$process->isSuccessful()) {
                return [
                    'success' => false,
                    'message' => 'La commande de redémarrage Gotenberg a échoué (code ' . $process->getExitCode() . ').',
                    'output' => $output !== '' ? $output : null,
                ];
            }

            sleep(2);
            $health = $this->checkGotenberg();

            return [
                'success' => $health['status'] === self::STATUS_OK,
                'message' => $health['status'] === self::STATUS_OK
                    ? 'Gotenberg a été relancé et répond sur /health.'
                    : 'Commande exécutée, mais Gotenberg ne répond pas encore normalement (' . $health['summary'] . ').',
                'output' => $output !== '' ? $output : null,
            ];
        }

        $dockerBin = $this->findDockerBinary();
        $socketWritable = file_exists('/var/run/docker.sock') && is_writable('/var/run/docker.sock');
        if ($dockerBin !== null && $socketWritable) {
            $containerName = $this->detectGotenbergDockerContainer($dockerBin);
            if ($containerName === null) {
                return [
                    'success' => false,
                    'message' => 'Aucun conteneur Docker Gotenberg trouvé (ex. app_gotenberg ou gotenberg).',
                    'output' => null,
                ];
            }

            $process = new Process([$dockerBin, 'restart', $containerName]);
            $process->setTimeout(30);
            $process->run();

            $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
            if (!$process->isSuccessful()) {
                return [
                    'success' => false,
                    'message' => sprintf('Échec de `docker restart %s` (code %d).', $containerName, (int)$process->getExitCode()),
                    'output' => $output !== '' ? $output : null,
                ];
            }

            sleep(2);
            $health = $this->checkGotenberg();

            return [
                'success' => $health['status'] === self::STATUS_OK,
                'message' => $health['status'] === self::STATUS_OK
                    ? sprintf('Conteneur %s relancé et opérationnel.', $containerName)
                    : sprintf('Conteneur %s relancé, statut actuel : %s.', $containerName, $health['summary']),
                'output' => $output !== '' ? $output : null,
            ];
        }

        return [
            'success' => false,
            'message' => 'Redémarrage automatique impossible depuis le conteneur web PHP (isolation Docker). Définissez GOTENBERG_RESTART_COMMAND dans .env.local (ex. webhook/sudo) ou exécutez sur l’hôte : `docker compose restart gotenberg` (ou `docker restart app_gotenberg`).',
            'output' => null,
        ];
    }

    private function detectGotenbergDockerContainer(string $dockerBin): ?string
    {
        $process = new Process([$dockerBin, 'ps', '--format', '{{.Names}}']);
        $process->setTimeout(5);
        $process->run();

        if (!$process->isSuccessful()) {
            return null;
        }

        $names = array_filter(array_map('trim', explode("\n", $process->getOutput())));
        foreach (['app_gotenberg', 'gotenberg', 'oreof-gotenberg'] as $preferred) {
            if (in_array($preferred, $names, true)) {
                return $preferred;
            }
        }

        foreach ($names as $name) {
            if (str_contains(strtolower($name), 'gotenberg')) {
                return $name;
            }
        }

        return null;
    }
}
