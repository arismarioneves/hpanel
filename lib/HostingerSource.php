<?php

declare(strict_types=1);

namespace HPanel;

/** APIs internas do hPanel. Único lugar que conhece URLs e headers da Hostinger. */
final class HostingerSource implements DataSource
{
    public const BASE = 'https://hpanel.hostinger.com';
    public const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    private const PAGE_SIZE = 25;
    private const MAX_PAGES = 50;
    private const KEY_EXISTS = 9999;
    /** Zona DNS do cliente: leitura, gravação (PATCH) e exclusão (DELETE) no mesmo caminho. */
    private const DNS_PATH = '/api/dns/v1/direct/zone/resource-records';
    /** Compartilhamento de conta: listagem, entrada (`/<id>/impersonate`) e saída. */
    private const ACCESS_PATH = '/api/auth/api/external/v1/access';
    /** Séries LVE (CloudLinux) devolvidas por metrics/lve, na ordem exibida. */
    public const METRICS = ['cpu', 'memory', 'ep', 'nproc', 'io', 'iops'];
    /** Conversa com o assistente de IA (Kodee): a resposta chega em text/event-stream. */
    private const ASSISTANT_PATH = '/api/message-hub/api/v2/jwt/conversation';
    private const WIDGET_VERSION = '22.31.1';
    /** Etapas do assistente que chegam sem `label`. */
    private const ASSISTANT_STAGES = [
        'understanding_request' => 'Entendendo a pergunta',
        'finding_best_path' => 'Buscando a melhor solução',
        'working_on_request' => 'Trabalhando na solicitação',
        'preparing_help' => 'Preparando a resposta',
    ];
    /** Situação de execução da tarefa cron; `unknown` (ou ausente) vira null. */
    private const CRON_STATUSES = ['running', 'idle', 'never_ran'];
    /** `resource_type` dos domínios registrados na Hostinger → tipo exibido pelo painel. */
    private const DOMAIN_KINDS = ['domain' => 'registered', 'free_domain' => 'free', 'domain_transfer' => 'transfer'];

    private const VPS_PATH = '/api/vps/v1';

    public function __construct(private HttpTransport $http, private string $token, private string $gaid)
    {
    }

    public function servers(): array
    {
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $resources = $this->json('GET', "/api/wh-api/api/hapi/v1/orders/websites?page={$page}&ownership=owned")['data']['resources'] ?? [];
            array_push($all, ...$resources);
            if (count($resources) < self::PAGE_SIZE) {
                break;
            }
        }
        return $all;
    }

    public function account(string $username, string $domain, int $orderId): array
    {
        return $this->json('GET', '/api/rest-hosting/v3/account', self::scope($username, $domain, $orderId))['data'] ?? [];
    }

    public function accountAccess(): array
    {
        $profile = $this->json('GET', '/api/auth/api/external/v1/profile')['data'] ?? [];
        // Gerenciando outra conta, o perfil passa a ser o dela e `access.manager` aponta para quem gerencia.
        if (is_array($profile['access']['manager'] ?? null)) {
            $email = self::str($profile['contact']['email'] ?? null);
            return ['managing' => $email ?? 'outra conta', 'accesses' => []];
        }
        $managed = $this->json('GET', self::ACCESS_PATH)['data']['managed_by_me'] ?? [];
        $accesses = [];
        foreach (is_array($managed) ? $managed : [] as $a) {
            if (!is_array($a) || ($a['status'] ?? null) !== 'active' || !is_int($a['id'] ?? null) || !is_string($a['email'] ?? null)) {
                continue;
            }
            $accesses[] = [
                'id' => $a['id'],
                'email' => $a['email'],
                'services' => is_array($a['allowed_orders'] ?? null) ? count($a['allowed_orders']) : 0,
            ];
        }
        return ['managing' => null, 'accesses' => $accesses];
    }

    public function manageAccount(int $accessId): ?array
    {
        return self::issuedToken($this->mutate('POST', self::ACCESS_PATH . '/' . $accessId . '/impersonate', [], null, 'A Hostinger recusou o acesso a essa conta.'));
    }

    public function exitManagedAccount(): ?array
    {
        return self::issuedToken($this->mutate('POST', self::ACCESS_PATH . '/exit-impersonation', [], null, 'A Hostinger recusou a saída da conta gerenciada.'));
    }

    /**
     * JWT novo que a Hostinger grava nos cookies `jwt` e `jwt_exp` ao trocar de conta.
     * @return array{token:string, exp:?int}|null
     */
    private static function issuedToken(array $r): ?array
    {
        $token = $r['cookies']['jwt'] ?? null;
        if (!is_string($token) || !Jwt::isWellFormed($token)) {
            return null;
        }
        $exp = $r['cookies']['jwt_exp'] ?? null;
        return ['token' => $token, 'exp' => is_string($exp) ? Jwt::cookieExpiry($exp) : null];
    }

    public function databases(string $username, string $domain, int $orderId, bool $onlyDomain): array
    {
        // `onlyAssigned=0` com `vhost` mistura os bancos do site com os sem vínculo; sem `vhost` vem a conta toda.
        $filter = $onlyDomain ? '&onlyAssigned=1&vhost=' . rawurlencode($domain) : '&onlyAssigned=0';
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $path = self::dbPath($username) . "?page={$page}&perPage=100{$filter}";
            $data = $this->json('GET', $path, self::scope($username, $domain, $orderId))['data'] ?? [];
            foreach (is_array($data['resources'] ?? null) ? $data['resources'] : [] as $db) {
                if (is_array($db) && is_string($db['name'] ?? null)) {
                    $all[] = self::database($db);
                }
            }
            if ($page >= (int) ($data['pagination']['totalPages'] ?? 1)) {
                break;
            }
        }
        return $all;
    }

    private static function database(array $db): array
    {
        $granted = [];
        $perms = is_array($db['permissions'] ?? null) ? $db['permissions'] : [];
        foreach (Validate::DB_PRIVILEGES as $p) {
            if (!empty($perms[$p])) {
                $granted[] = $p;
            }
        }
        return [
            'name' => $db['name'],
            'user' => (string) ($db['user'] ?? ''),
            'domain' => self::str($db['vhost'] ?? null),
            'permissions' => $granted,
            'createdAt' => self::str($db['createdAt'] ?? null),
            'diskUsageMb' => (float) ($db['diskUsageMb'] ?? 0),
            'maxSizeMb' => (float) ($db['maxSizeMb'] ?? 0),
        ];
    }

    public function createDatabase(string $username, string $domain, int $orderId, string $name, string $user, #[\SensitiveParameter] string $password): void
    {
        $this->mutate('POST', self::dbPath($username), self::scope($username, $domain, $orderId), [
            'vhost' => $domain,
            'name' => $name,
            'user' => $user,
            'password' => $password,
        ], 'A Hostinger recusou esse banco. Confira se o nome e o usuário já existem ou se o limite do plano foi atingido.');
    }

    public function deleteDatabase(string $username, string $domain, int $orderId, string $db): void
    {
        $this->mutate('DELETE', self::dbPath($username, $db), self::scope($username, $domain, $orderId), null, 'A Hostinger recusou a exclusão desse banco.');
    }

    public function changeDatabasePassword(string $username, string $domain, int $orderId, string $db, #[\SensitiveParameter] string $password): void
    {
        $this->mutate('PATCH', self::dbPath($username, $db) . '/change-password', self::scope($username, $domain, $orderId), ['password' => $password], 'A Hostinger recusou essa senha.');
    }

    public function setDatabasePermissions(string $username, string $domain, int $orderId, string $db, array $granted): void
    {
        // Sempre as 18 chaves: a Hostinger trata chave ausente/desconhecida como revogação de tudo.
        $permissions = [];
        foreach (Validate::DB_PRIVILEGES as $p) {
            $permissions[$p] = in_array($p, $granted, true) ? 1 : 0;
        }
        $this->mutate('PATCH', self::dbPath($username, $db) . '/change-permissions', self::scope($username, $domain, $orderId), ['permissions' => $permissions], 'A Hostinger recusou essas permissões.');
    }

    public function repairDatabase(string $username, string $domain, int $orderId, string $db): void
    {
        $this->mutate('PATCH', self::dbPath($username, $db) . '/repair', self::scope($username, $domain, $orderId), null, 'A Hostinger recusou o reparo desse banco.');
    }

    public function setDatabaseSite(string $username, string $domain, int $orderId, string $db, string $site): void
    {
        $this->mutate('PATCH', self::dbPath($username, $db) . '/change-vhost', self::scope($username, $domain, $orderId), ['vhost' => $site], 'A Hostinger recusou vincular esse banco ao site.');
    }

    public function remoteConnections(string $username, string $domain, int $orderId): array
    {
        $data = $this->json('GET', self::dbPath($username) . '/remote-connections', self::scope($username, $domain, $orderId))['data'] ?? [];
        $list = [];
        foreach (is_array($data) ? $data : [] as $c) {
            if (is_array($c) && is_string($c['databaseName'] ?? null) && is_string($c['ip'] ?? null)) {
                $list[] = ['db' => $c['databaseName'], 'user' => (string) ($c['databaseUser'] ?? ''), 'ip' => $c['ip']];
            }
        }
        return $list;
    }

    public function addRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void
    {
        $this->mutate('POST', self::dbPath($username, $db) . '/remote-connections', self::scope($username, $domain, $orderId), ['ip' => $ip], 'A Hostinger recusou esse acesso remoto. Confira o IP.');
    }

    public function deleteRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void
    {
        $this->mutate('DELETE', self::dbPath($username, $db) . '/remote-connections', self::scope($username, $domain, $orderId), ['ip' => $ip], 'A Hostinger recusou remover esse acesso remoto.');
    }

    public function phpMyAdminLink(string $username, string $db, string $domain, int $orderId): string
    {
        $path = self::accountPath($username) . '/databases/' . rawurlencode($db) . '/phpmyadmin-link';
        return self::link($this->json('GET', $path, self::scope($username, $domain, $orderId)));
    }

    public function fileBrowserLink(string $username, string $domain, int $orderId): string
    {
        $path = self::accountPath($username) . '/file-browser-link?vhost=' . rawurlencode($domain) . '&locale=pt_BR';
        return self::link($this->json('GET', $path, self::scope($username, $domain, $orderId)));
    }

    public function rootFileBrowserLink(string $username, string $domain, int $orderId): string
    {
        // Sem `vhost` a Hostinger abre o gerenciador na raiz da conta (todos os sites).
        $path = self::accountPath($username) . '/file-browser-link?locale=pt_BR';
        return self::link($this->json('GET', $path, self::scope($username, $domain, $orderId)));
    }

    public function metrics(string $username, string $domain, int $orderId, int $rangeMinutes, int $stepMinutes): array
    {
        $path = self::accountPath($username) . "/metrics/lve?rangeMinutes={$rangeMinutes}&stepSizeMinutes={$stepMinutes}";
        $data = $this->json('GET', $path, self::scope($username, $domain, $orderId))['data'] ?? [];
        $series = [];
        foreach (self::METRICS as $key) {
            $m = $data[$key] ?? null;
            if (!is_array($m) || !is_array($m['datapoints'] ?? null)) {
                continue;
            }
            $points = [];
            foreach ($m['datapoints'] as $p) {
                if (is_array($p) && isset($p['timestamp'])) {
                    $points[] = [(int) $p['timestamp'], (float) ($p['usage'] ?? 0), (int) ($p['faults'] ?? 0)];
                }
            }
            $series[$key] = ['limit' => (float) ($m['limit'] ?? 0), 'points' => $points];
        }
        // O balde mais recente ainda não foi agregado e chega zerado em todas as séries: descartar.
        while ($series !== [] && self::lastBucketEmpty($series)) {
            foreach ($series as &$s) {
                array_pop($s['points']);
            }
            unset($s);
        }
        return $series;
    }

    private static function lastBucketEmpty(array $series): bool
    {
        foreach ($series as $s) {
            $last = end($s['points']);
            if ($last === false || $last[1] > 0) {
                return false;
            }
        }
        return true;
    }

    public function malware(string $username, string $domain, int $orderId): array
    {
        $d = $this->json('GET', self::accountPath($username) . '/malware/overview', self::scope($username, $domain, $orderId))['data'] ?? [];
        return [
            'protection' => ($d['activeProtection'] ?? null) === 'enabled',
            'status' => self::str($d['lastReportedStatus'] ?? null),
            'scanStatus' => self::str($d['scanStatus'] ?? null),
            'lastScanEnd' => self::str($d['lastScanEnd'] ?? null),
            'compromised' => (int) ($d['compromisedNonRemediated'] ?? $d['compromised'] ?? 0),
            'malicious' => (int) ($d['maliciousNonRemediated'] ?? $d['malicious'] ?? 0),
        ];
    }

    public function cronJobs(string $username, string $domain, int $orderId): array
    {
        $data = $this->json('GET', self::cronPath($username), self::scope($username, $domain, $orderId))['data'] ?? [];
        $jobs = [];
        foreach (is_array($data) ? $data : [] as $job) {
            if (is_array($job) && is_string($job['pwkey'] ?? null) && is_string($job['time'] ?? null) && is_string($job['command'] ?? null)) {
                $status = $job['status'] ?? null;
                $jobs[] = [
                    'id' => $job['pwkey'],
                    'time' => $job['time'],
                    'command' => $job['command'],
                    'status' => in_array($status, self::CRON_STATUSES, true) ? $status : null,
                    'lastRunAt' => self::str($job['lastRunAt'] ?? null),
                ];
            }
        }
        return $jobs;
    }

    public function runCronJob(string $username, string $domain, int $orderId, string $id): void
    {
        $r = $this->raw('POST', self::cronPath($username) . '/' . rawurlencode($id) . '/run', self::scope($username, $domain, $orderId));
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return;
        }
        if ($r['status'] === 409) {
            throw ApiError::conflict('Esta tarefa já está em execução.');
        }
        $this->fail($r['status'], 'POST cron-jobs run');
    }

    public function createCronJob(string $username, string $domain, int $orderId, string $time, string $command): void
    {
        $r = $this->raw('POST', self::cronPath($username), self::scope($username, $domain, $orderId), ['time' => $time, 'command' => $command]);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return;
        }
        // 4xx (exceto 401) é recusa da própria Hostinger (horário/comando inválido): a mensagem ajuda o usuário.
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? 'A Hostinger recusou essa tarefa cron. Confira o horário e o comando.');
        }
        $this->fail($r['status'], 'POST cron-jobs');
    }

    public function deleteCronJob(string $username, string $domain, int $orderId, string $id): void
    {
        $this->json('DELETE', self::cronPath($username) . '/' . rawurlencode($id), self::scope($username, $domain, $orderId));
    }

    public function cronJobOutput(string $username, string $domain, int $orderId, string $id): string
    {
        $path = self::cronPath($username) . '/' . rawurlencode($id) . '/output';
        return (string) ($this->json('GET', $path, self::scope($username, $domain, $orderId))['data']['output'] ?? '');
    }

    public function phpVersion(string $username, string $domain, int $orderId): array
    {
        $d = $this->json('GET', self::phpPath($username, $domain), self::scope($username, $domain, $orderId))['data'] ?? [];
        $labels = [];
        foreach ([$d['olderVersions'] ?? [], $d['newerVersions'] ?? []] as $group) {
            foreach (is_array($group) ? $group : [] as $version => $label) {
                $labels[(string) $version] = (string) $label;
            }
        }
        $current = isset($d['version']) ? (string) $d['version'] : null;
        if ($current !== null) {
            $labels[$current] = 'PHP ' . $current;
        }
        uksort($labels, 'version_compare');
        $versions = [];
        foreach ($labels as $version => $label) {
            $versions[] = ['version' => (string) $version, 'label' => $label];
        }
        return ['current' => $current, 'currentFull' => isset($d['versionFull']) ? (string) $d['versionFull'] : null, 'versions' => $versions];
    }

    public function setPhpVersion(string $username, string $domain, int $orderId, string $version): void
    {
        $r = $this->raw('PATCH', self::phpPath($username, $domain), self::scope($username, $domain, $orderId), ['phpVersion' => $version]);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return; // corpo vazio também é sucesso
        }
        if ($r['status'] === 401) {
            $this->fail(401, 'PATCH php/version');
        }
        // A Hostinger aplica a troca mas costuma segurar a resposta até estourar o tempo (ou devolver erro):
        // a versão atual é quem diz se deu certo.
        if ($this->phpVersion($username, $domain, $orderId)['current'] === $version) {
            return;
        }
        $this->fail($r['status'], 'PATCH php/version');
    }

    public function gitRepos(string $username, string $domain, int $orderId): array
    {
        $data = $this->json('GET', self::gitPath($username, $domain), self::scope($username, $domain, $orderId))['data'] ?? [];
        $repos = [];
        foreach (is_array($data) ? $data : [] as $repo) {
            if (!is_array($repo)) {
                continue;
            }
            $auto = is_array($repo['autoDeployInfo'] ?? null) ? $repo['autoDeployInfo'] : [];
            $repos[] = [
                'id' => (int) ($repo['id'] ?? 0),
                'repoUrl' => (string) ($repo['repoUrl'] ?? ''),
                'branch' => (string) ($repo['branch'] ?? ''),
                'installPath' => trim((string) ($repo['installPath'] ?? ''), '/'),
                'webhookUrl' => self::str($auto['webhookUrl'] ?? null),
                'webhookProvider' => self::str($auto['webhookProvider'] ?? null),
                'webhookSetupUrl' => self::str($auto['webhookSetupUrl'] ?? null),
            ];
        }
        return $repos;
    }

    public function createGitRepo(string $username, string $domain, int $orderId, string $repository, string $branch, string $directory): void
    {
        $r = $this->raw('POST', self::gitPath($username, $domain), self::scope($username, $domain, $orderId), [
            'repository' => $repository,
            'branch' => $branch,
            'directory' => $directory,
        ]);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return;
        }
        // 4xx aqui é recusa do próprio Git (repositório inacessível, pasta não vazia): a mensagem ajuda o usuário.
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? 'A Hostinger recusou esse repositório. Confira a URL, a branch e se a pasta de destino está vazia.');
        }
        $this->fail($r['status'], 'POST git-repos');
    }

    public function deleteGitRepo(string $username, string $domain, int $orderId, int $repoId): void
    {
        $this->json('DELETE', self::gitPath($username, $domain) . '/' . $repoId, self::scope($username, $domain, $orderId));
    }

    public function deployGitRepo(string $username, string $domain, int $orderId, int $repoId): void
    {
        $r = $this->raw('PUT', self::gitPath($username, $domain) . '/' . $repoId . '/deploy', self::scope($username, $domain, $orderId));
        if ($r['status'] < 200 || $r['status'] >= 300) {
            $this->fail($r['status'], 'PUT git-repos deploy');
        }
    }

    public function gitRepoOutput(string $username, string $domain, int $orderId, int $repoId): string
    {
        $path = self::gitPath($username, $domain) . '/' . $repoId . '/output';
        return (string) ($this->json('GET', $path, self::scope($username, $domain, $orderId))['data']['output'] ?? '');
    }

    public function gitKey(string $username, string $domain, int $orderId): ?string
    {
        $key = $this->json('GET', self::accountPath($username) . '/git-key', self::scope($username, $domain, $orderId))['data']['publicKey'] ?? null;
        return is_string($key) && $key !== '' ? $key : null;
    }

    public function createGitKey(string $username, string $domain, int $orderId): string
    {
        $r = $this->raw('POST', self::accountPath($username) . '/git-key', self::scope($username, $domain, $orderId));
        $key = $r['json']['data']['publicKey'] ?? null;
        if ($r['status'] >= 200 && $r['status'] < 300 && is_string($key) && $key !== '') {
            return $key;
        }
        if (($r['json']['errorCode'] ?? null) === self::KEY_EXISTS) {
            return $this->gitKey($username, $domain, $orderId) ?? throw ApiError::upstream();
        }
        $this->fail($r['status'], 'POST git-key');
    }

    public function deleteGitKey(string $username, string $domain, int $orderId): void
    {
        $this->json('DELETE', self::accountPath($username) . '/git-key', self::scope($username, $domain, $orderId));
    }

    public function registeredDomains(): array
    {
        $data = $this->json('GET', '/api/domains/api/direct/resources/pro')['data'] ?? [];
        $domains = [];
        foreach (is_array($data) ? $data : [] as $r) {
            $kind = is_array($r) ? (self::DOMAIN_KINDS[$r['resource_type'] ?? ''] ?? null) : null;
            if ($kind === null || !is_string($r['title'] ?? null) || $r['title'] === '') {
                continue;
            }
            $expires = self::str($r['expires_at'] ?? null);
            $domains[] = [
                'domain' => strtolower($r['title']),
                'kind' => $kind,
                'status' => (string) ($r['status'] ?? ''),
                'expiresAt' => $expires !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $expires) === 1 ? substr($expires, 0, 10) : null,
            ];
        }
        return $domains;
    }

    public function hostedDomains(): array
    {
        $query = '?types%5B%5D=main&types%5B%5D=addon&types%5B%5D=parked&includePreviewDomains=0';
        $data = $this->json('GET', '/api/wh-api/api/hapi/v1/domains' . $query)['data'] ?? [];
        $domains = [];
        foreach (is_array($data) ? $data : [] as $d) {
            if (!is_array($d) || !is_string($d['vhost'] ?? null) || !in_array($d['type'] ?? null, ['main', 'addon', 'parked'], true) || !is_int($d['orderId'] ?? null)) {
                continue;
            }
            $domains[] = [
                'domain' => strtolower($d['vhost']),
                'type' => $d['type'],
                'orderId' => $d['orderId'],
                'isSubdomain' => ($d['isSubdomain'] ?? false) === true,
                'enabled' => ($d['isEnabled'] ?? true) !== false,
            ];
        }
        return $domains;
    }

    public function verifyDomain(string $domain): array
    {
        $r = $this->raw('POST', '/api/wh-api/api/hapi/v1/domains/verify-ownership', [], ['domains' => [$domain]]);
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? 'A Hostinger não aceita esse domínio. Confira se ele está escrito certo.');
        }
        if ($r['status'] < 200 || $r['status'] >= 300) {
            $this->fail($r['status'], 'POST verify-ownership');
        }
        $item = $r['json']['data'][0] ?? null;
        if (!is_array($item)) {
            $this->fail(502, 'POST verify-ownership');
        }
        return [
            'domain' => $domain,
            'accessible' => ($item['accessible'] ?? false) === true,
            'txt' => self::str($item['txtToVerify'] ?? null),
        ];
    }

    public function createWebsite(int $orderId, string $domain): void
    {
        $r = $this->raw('POST', "/api/wh-api/api/hapi/v1/orders/{$orderId}/onboardings", [], ['domain' => $domain]);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return;
        }
        if ($r['status'] === 409) {
            throw ApiError::conflict('Esse domínio já tem um site (ou uma criação em andamento) nesta conta.');
        }
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? 'A Hostinger recusou criar o site. Confira o domínio e o limite de sites do plano.');
        }
        $this->fail($r['status'], 'POST onboardings');
    }

    public function websiteSetupStatus(int $orderId, string $domain): ?string
    {
        $query = '?orderId=' . $orderId . '&domain=' . rawurlencode($domain);
        $data = $this->json('GET', '/api/wh-api/api/hapi/v1/onboardings' . $query)['data'] ?? [];
        foreach (is_array($data) ? $data : [] as $o) {
            if (is_array($o) && strtolower((string) ($o['domain'] ?? '')) === $domain) {
                // A Hostinger às vezes anexa detalhes depois de `:` (`failed:timeout`).
                $status = strtok((string) ($o['status'] ?? ''), ':');
                return match ($status) {
                    'failed', 'cancelled' => 'failed',
                    'completed', 'activated' => 'done',
                    default => 'pending',
                };
            }
        }
        return null;
    }

    public function dnsZone(string $domain): array
    {
        $query = '?domain=' . rawurlencode($domain);
        $data = $this->json('GET', self::DNS_PATH . $query)['data'] ?? [];
        $records = [];
        foreach (is_array($data) ? $data : [] as $set) {
            if (!is_array($set) || !is_string($set['name'] ?? null) || !is_string($set['type'] ?? null)) {
                continue;
            }
            $contents = [];
            foreach (is_array($set['records'] ?? null) ? $set['records'] : [] as $record) {
                if (is_array($record) && is_string($record['content'] ?? null)) {
                    $contents[] = self::unquote($record['content']);
                }
            }
            if ($contents !== []) {
                $records[] = ['name' => $set['name'], 'type' => $set['type'], 'ttl' => (int) ($set['ttl'] ?? 0), 'contents' => $contents];
            }
        }
        $ns = $this->json('GET', '/api/dns/v1/direct/nameservers' . $query)['data']['nameservers'] ?? [];
        return [
            'nameservers' => array_values(array_filter(is_array($ns) ? $ns : [], 'is_string')),
            'records' => $records,
        ];
    }

    public function saveDnsRecords(string $domain, string $name, string $type, int $ttl, array $contents, bool $overwrite): void
    {
        $r = $this->raw('PATCH', self::DNS_PATH, [], [
            'domain' => $domain,
            'resource_records' => [[
                'name' => $name,
                'type' => $type,
                'ttl' => $ttl,
                'records' => array_map(static fn(string $c): array => ['content' => $c, 'disabled' => false], array_values($contents)),
            ]],
            'overwrite' => $overwrite,
        ]);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return;
        }
        // 4xx aqui é recusa da própria zona (conteúdo fora do formato do tipo, conflito com outro registro).
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? 'A Hostinger recusou esse registro. Confira o tipo, o nome e o conteúdo.');
        }
        $this->fail($r['status'], 'PATCH dns zone');
    }

    public function deleteDnsRecords(string $domain, string $name, string $type): void
    {
        $this->json('DELETE', self::DNS_PATH, [], ['domain' => $domain, 'filters' => [['name' => $name, 'type' => $type]]]);
    }

    /** A Hostinger devolve TXT/SPF entre aspas e aceita a gravação sem elas; o painel trabalha sempre sem. */
    private static function unquote(string $content): string
    {
        $inner = strlen($content) >= 2 && str_starts_with($content, '"') && str_ends_with($content, '"')
            ? substr($content, 1, -1)
            : null;
        return $inner !== null && !str_contains($inner, '"') ? $inner : $content;
    }

    public function assistant(string $message, ?string $domain, callable $onEvent): void
    {
        $body = json_encode([
            'message' => $message,
            'current_url' => self::BASE . ($domain === null ? '/' : '/websites/' . rawurlencode($domain)),
            'client_timezone' => 'America/Sao_Paulo',
            'horizons_datacenter_code' => 'phoenix',
            'cs_metadata' => new \stdClass(),
            'request_id' => self::uuid(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headers = [
            'accept: text/event-stream',
            'accept-language: pt-BR,pt;q=0.9,en;q=0.8',
            'content-type: application/json',
            'origin: ' . self::BASE,
            'referer: ' . self::BASE . '/',
            'user-agent: ' . self::UA,
            'x-widget-language: pt_BR',
            'x-widget-version: ' . self::WIDGET_VERSION,
        ];
        $parser = new SseParser();
        $attempt = null;
        $done = false;
        $status = $this->http->stream('POST', self::BASE . self::ASSISTANT_PATH, $headers, 'jwt=' . $this->token . '; language=pt_BR', $body,
            static function (string $chunk) use ($parser, $onEvent, &$attempt, &$done): void {
                foreach ($parser->push($chunk) as [$name, $raw]) {
                    $data = json_decode($raw, true);
                    $event = !$done && is_array($data) ? self::assistantEvent($name, $data, $attempt) : null;
                    if ($event !== null) {
                        $done = $event['type'] === 'done';
                        $onEvent($event);
                    }
                }
            });
        if ($status < 200 || $status >= 300) {
            $this->fail($status, 'POST assistant');
        }
        if (!$done) {
            error_log('HPanel upstream POST assistant: resposta terminou sem "completed"');
            throw ApiError::upstream();
        }
    }

    /**
     * Evento do stream da Hostinger → evento do painel (null = ignorado).
     * `$attempt` é a tentativa em curso: texto de uma tentativa nova substitui o da anterior.
     */
    private static function assistantEvent(string $name, array $d, ?string &$attempt): ?array
    {
        switch ($name) {
            case 'progress':
                $stage = is_string($d['stage'] ?? null) ? (self::ASSISTANT_STAGES[$d['stage']] ?? null) : null;
                $label = self::label($d['label'] ?? null) ?? $stage;
                return $label === null ? null : ['type' => 'progress', 'label' => $label];
            case 'visual':
                $visual = is_array($d['visual'] ?? null) ? $d['visual'] : [];
                $tool = ($visual['name'] ?? null) === 'toolCall' ? self::label($visual['payload']['tool'] ?? null) : null;
                return $tool === null ? null : ['type' => 'tool', 'name' => $tool];
            case 'text':
                if (!is_string($d['text'] ?? null)) {
                    return null;
                }
                $id = is_scalar($d['attempt_id'] ?? null) ? (string) $d['attempt_id'] : null;
                $reset = $id !== $attempt;
                $attempt = $id;
                return ['type' => 'text', 'text' => $d['text'], 'reset' => $reset];
            case 'completed':
                $content = $d['message']['content'] ?? null;
                return ['type' => 'done', 'text' => is_string($content) ? $content : null, 'handoff' => !empty($d['handoff'])];
            default:
                return null;
        }
    }

    /** Texto curto de uma linha vindo da Hostinger (etapa, nome de ferramenta). */
    private static function label(mixed $v): ?string
    {
        $s = is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v) ?? '') : '';
        return $s !== '' && mb_strlen($s) <= 120 ? $s : null;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public function vpsList(): array
    {
        $data = $this->json('GET', self::VPS_PATH . '/virtual-machine')['data'] ?? [];
        $list = [];
        foreach (is_array($data) ? $data : [] as $vm) {
            if (is_array($vm) && is_int($vm['id'] ?? null)) {
                $list[] = self::vps($vm);
            }
        }
        return $list;
    }

    private static function vps(array $vm): array
    {
        $ips = [];
        foreach (['ipv4' => 'IPv4', 'ipv6' => 'IPv6'] as $key => $type) {
            foreach (is_array($vm[$key] ?? null) ? $vm[$key] : [] as $ip) {
                if (is_array($ip) && is_string($ip['address'] ?? null)) {
                    $ips[] = ['type' => $type, 'address' => $ip['address'], 'ptr' => self::str($ip['ptr'] ?? null)];
                }
            }
        }
        $meta = is_array($vm['metadata'] ?? null) ? $vm['metadata'] : [];
        $node = is_array($vm['node'] ?? null) ? $vm['node'] : [];
        $number = static fn(mixed $v): float => (float) str_replace(',', '', (string) ($v ?? 0));
        return [
            'id' => $vm['id'],
            'hostname' => (string) ($vm['hostname'] ?? ''),
            'label' => self::str($vm['label'] ?? null),
            'plan' => self::str($meta['plan_title'] ?? null),
            'state' => (string) ($vm['state'] ?? ''),
            'locked' => ($vm['actions_lock'] ?? 'unlocked') !== 'unlocked',
            'ip' => $ips !== [] && $ips[0]['type'] === 'IPv4' ? $ips[0]['address'] : null,
            'ips' => $ips,
            'os' => self::str($vm['template']['label'] ?? null),
            'cpus' => (int) ($vm['cpus'] ?? 0),
            'memoryMb' => (int) ($vm['memory'] ?? 0),
            'diskMb' => (int) ($vm['disk_space'] ?? 0),
            'diskUsedMb' => $number($vm['disk_usage'] ?? 0),
            'bandwidthMb' => $number($vm['bandwidth'] ?? 0),
            'bandwidthUsedMb' => $number($vm['bandwidth_used'] ?? 0),
            'dataCenterId' => (int) ($vm['data_center_id'] ?? 0),
            'ns1' => self::str($vm['ns1'] ?? null),
            'ns2' => self::str($vm['ns2'] ?? null),
            'defaultNs1' => self::str($node['ns1'] ?? null),
            'defaultNs2' => self::str($node['ns2'] ?? null),
            'expiresAt' => self::str($meta['expires_at'] ?? null),
            'firewallId' => is_int($vm['firewall_group_id'] ?? null) ? $vm['firewall_group_id'] : null,
        ];
    }

    public function vpsDataCenters(): array
    {
        $data = $this->json('GET', self::VPS_PATH . '/data-centers')['data'] ?? [];
        $names = [];
        foreach (is_array($data) ? $data : [] as $dc) {
            if (is_array($dc) && is_int($dc['id'] ?? null) && is_string($dc['city'] ?? null)) {
                $country = self::str($dc['location'] ?? null);
                $names[$dc['id']] = $dc['city'] . ($country === null ? '' : ' (' . strtoupper($country) . ')');
            }
        }
        return $names;
    }

    public function vpsOverview(int $vpsId): array
    {
        $vm = self::vmPath($vpsId);
        $stats = $this->optional(self::VPS_PATH . "/virtual-machine/{$vpsId}/overview-stats");
        $metrics = $this->optional("/api/vps/v2/virtual-machine/{$vpsId}/metrics/daily");
        $schedule = $this->optional("{$vm}/schedule");
        // 422 com o código 2042 é a resposta da Hostinger para "scanner não instalado".
        $scanner = $this->raw('GET', "{$vm}/monarx/check");

        $s = $stats['data'] ?? null;
        $m = $metrics['data'] ?? null;
        $frequency = $schedule['data'][0] ?? null;
        return [
            'stats' => is_array($s) ? [
                'firewallRules' => (int) ($s['active_firewall_rules_count'] ?? 0),
                'firewallActive' => ($s['is_firewall_active'] ?? false) === true,
                'snapshots' => (int) ($s['snapshot_count'] ?? 0),
                'backups' => (int) ($s['backup_count'] ?? 0),
            ] : null,
            'metrics' => is_array($m) ? self::vpsMetrics($m) : null,
            'backupDays' => is_array($frequency) && ($frequency['state'] ?? null) === 'enabled' ? (int) ($frequency['frequence'] ?? 0) : null,
            'malware' => match (true) {
                $scanner['status'] >= 200 && $scanner['status'] < 300 => true,
                ($scanner['json']['error']['code'] ?? null) === 2042 => false,
                default => null,
            },
        ];
    }

    private static function vpsMetrics(array $m): array
    {
        $points = [];
        $memoryTotal = 0;
        $uptime = null;
        foreach (is_array($m['points'] ?? null) ? $m['points'] : [] as $p) {
            if (!is_array($p) || !isset($p['timestamp'])) {
                continue;
            }
            $points[] = [
                (int) $p['timestamp'],
                (float) ($p['cpu_usage']['avg'] ?? 0),
                (float) ($p['memory']['used_avg'] ?? 0),
                (float) ($p['bandwidth']['in'] ?? 0),
                (float) ($p['bandwidth']['out'] ?? 0),
            ];
            $memoryTotal = (float) ($p['memory']['total'] ?? $memoryTotal);
            $uptime = isset($p['uptime']) ? (int) $p['uptime'] : $uptime;
        }
        return ['points' => $points, 'memoryTotal' => $memoryTotal, 'uptime' => $uptime];
    }

    public function vpsPower(int $vpsId, string $action): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . "/{$action}", null, 'A Hostinger recusou essa ação no servidor.');
    }

    public function vpsConsoleLink(int $vpsId): string
    {
        return self::link($this->json('GET', self::vmPath($vpsId) . '/enable-vnc'), 'url');
    }

    public function vpsSshKeys(int $vpsId): array
    {
        $data = $this->json('GET', self::vmPath($vpsId) . '/ssh-keys')['data'] ?? [];
        $keys = [];
        foreach (is_array($data) ? $data : [] as $k) {
            if (is_array($k) && is_string($k['key'] ?? null)) {
                $keys[] = ['name' => self::str($k['name'] ?? null), 'key' => $k['key']];
            }
        }
        return $keys;
    }

    public function addVpsSshKey(int $vpsId, string $key): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . '/ssh-keys', ['keys' => [$key]], 'A Hostinger recusou essa chave SSH.');
    }

    public function deleteVpsSshKey(int $vpsId, string $key): void
    {
        $this->vpsMutate('DELETE', self::vmPath($vpsId) . '/ssh-keys', ['keys' => [$key]], 'A Hostinger recusou remover essa chave SSH.');
    }

    public function setVpsRootPassword(int $vpsId, #[\SensitiveParameter] string $password): void
    {
        $this->vpsMutate('PATCH', self::vmPath($vpsId) . '/reset-root-password', ['password' => $password], 'A Hostinger recusou essa senha.');
    }

    public function setVpsHostname(int $vpsId, string $hostname): void
    {
        $this->vpsMutate('PATCH', self::vmPath($vpsId) . '/set-hostname', ['hostname' => $hostname], 'A Hostinger recusou esse nome de host.');
    }

    public function setVpsNameservers(int $vpsId, array $resolvers): void
    {
        $this->vpsMutate('PATCH', self::vmPath($vpsId) . '/set-nameservers', $resolvers, 'A Hostinger recusou esses resolvedores DNS.');
    }

    public function resetVpsFirewallConfig(int $vpsId): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . '/reset-firewall', null, 'A Hostinger recusou redefinir o firewall deste servidor.');
    }

    public function resetVpsSsh(int $vpsId): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . '/reset-ssh', null, 'A Hostinger recusou redefinir o SSH deste servidor.');
    }

    public function cleanVpsLogs(int $vpsId): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . '/disk-cleanup', null, 'A Hostinger recusou a limpeza de logs.');
    }

    public function firewalls(): array
    {
        $data = $this->json('GET', self::VPS_PATH . '/firewall')['data'] ?? [];
        $list = [];
        foreach (is_array($data) ? $data : [] as $group) {
            if (!is_array($group) || !is_int($group['id'] ?? null)) {
                continue;
            }
            $rules = [];
            foreach (is_array($group['rules'] ?? null) ? $group['rules'] : [] as $r) {
                if (is_array($r) && is_int($r['id'] ?? null)) {
                    $rules[] = [
                        'id' => $r['id'],
                        'action' => (string) ($r['action'] ?? 'accept'),
                        'protocol' => (string) ($r['protocol'] ?? ''),
                        'port' => (string) ($r['port'] ?? ''),
                        'source' => (string) ($r['source'] ?? ''),
                        'sourceDetail' => (string) ($r['source_detail'] ?? ''),
                    ];
                }
            }
            $list[] = [
                'id' => $group['id'],
                'name' => (string) ($group['name'] ?? ''),
                'synced' => (bool) ($group['is_synced'] ?? $group['synced'] ?? true),
                'vpsCount' => is_array($group['virtual_machines'] ?? null) ? count($group['virtual_machines']) : 0,
                'rules' => $rules,
            ];
        }
        return $list;
    }

    public function createFirewall(string $name): void
    {
        $this->vpsMutate('POST', self::VPS_PATH . '/firewall', ['name' => $name], 'A Hostinger recusou criar esse firewall.');
    }

    public function renameFirewall(int $firewallId, string $name): void
    {
        $this->vpsMutate('PATCH', self::firewallPath($firewallId), ['name' => $name], 'A Hostinger recusou renomear esse firewall.');
    }

    public function deleteFirewall(int $firewallId): void
    {
        $this->vpsMutate('DELETE', self::firewallPath($firewallId), null, 'A Hostinger recusou excluir esse firewall. Desative-o nos servidores antes.');
    }

    public function saveFirewallRule(int $firewallId, ?int $ruleId, array $rule): void
    {
        $this->vpsMutate(
            $ruleId === null ? 'POST' : 'PATCH',
            self::firewallPath($firewallId) . '/rules' . ($ruleId === null ? '' : "/{$ruleId}"),
            [
                'action' => $rule['action'],
                'protocol' => $rule['protocol'],
                'port' => $rule['port'],
                'source' => $rule['source'],
                'source_detail' => $rule['sourceDetail'],
            ],
            'A Hostinger recusou essa regra. Confira o protocolo, a porta e a origem.',
        );
    }

    public function deleteFirewallRule(int $firewallId, int $ruleId): void
    {
        $this->vpsMutate('DELETE', self::firewallPath($firewallId) . "/rules/{$ruleId}", null, 'A Hostinger recusou excluir essa regra.');
    }

    public function vpsFirewallAction(int $vpsId, int $firewallId, string $action): void
    {
        $this->vpsMutate('POST', self::vmPath($vpsId) . "/firewall/{$firewallId}/{$action}", null, 'A Hostinger recusou essa ação no firewall.');
    }

    /** As mutações de VPS levam a chave de idempotência que o hPanel envia. */
    private function vpsMutate(string $method, string $path, ?array $body, string $refusal): void
    {
        $this->mutate($method, $path, ['idempotency-key: ' . bin2hex(random_bytes(32))], $body, $refusal);
    }

    /** Leitura complementar: falha vira null sem derrubar a tela (sessão expirada continua sendo erro). */
    private function optional(string $path): ?array
    {
        try {
            return $this->json('GET', $path);
        } catch (ApiError $e) {
            if ($e->errorCode === 'session_expired') {
                throw $e;
            }
            return null;
        }
    }

    private static function vmPath(int $vpsId): string
    {
        return self::VPS_PATH . "/virtual-machine/{$vpsId}";
    }

    private static function firewallPath(int $firewallId): string
    {
        return self::VPS_PATH . "/firewall/{$firewallId}";
    }

    /** @return array{status:int, json:?array, cookies:array<string,string>} */
    private function raw(string $method, string $path, array $headers = [], ?array $body = null): array
    {
        $base = [
            'accept: application/json;charset=utf-8',
            'accept-language: pt-BR,pt;q=0.9,en;q=0.8',
            'referer: ' . self::BASE . '/',
            'user-agent: ' . self::UA,
        ];
        if ($method !== 'GET') {
            $base[] = 'content-type: application/json';
            $base[] = 'origin: ' . self::BASE;
        }
        $url = self::BASE . $path . (str_contains($path, '?') ? '&' : '?') . 'gaid=' . rawurlencode($this->gaid);
        $payload = $method === 'GET' ? null : json_encode($body ?? new \stdClass());
        $r = $this->http->send($method, $url, array_merge($base, $headers), 'jwt=' . $this->token . '; language=pt_BR', $payload);
        $json = $r['body'] !== null && $r['body'] !== '' ? json_decode($r['body'], true) : null;
        return ['status' => $r['status'], 'json' => is_array($json) ? $json : null, 'cookies' => $r['cookies'] ?? []];
    }

    private function json(string $method, string $path, array $headers = [], ?array $body = null): array
    {
        $r = $this->raw($method, $path, $headers, $body);
        $ok = $r['status'] >= 200 && $r['status'] < 300;
        if ($ok && ($r['json'] !== null || $method === 'DELETE')) {
            return $r['json'] ?? [];
        }
        $this->fail($ok ? 502 : $r['status'], "{$method} {$path}");
    }

    /**
     * Mutação sem corpo útil na resposta (a Hostinger devolve 204). 4xx (exceto 401) é recusa da própria
     * Hostinger (nome em uso, senha fraca, IP inválido): vira `invalid_input` com a mensagem dela ou `$refusal`.
     *
     * @return array{status:int, json:?array, cookies:array<string,string>}
     */
    private function mutate(string $method, string $path, array $headers, ?array $body, string $refusal): array
    {
        $r = $this->raw($method, $path, $headers, $body);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return $r;
        }
        if ($r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 401) {
            throw ApiError::invalid(self::reason($r['json']) ?? $refusal);
        }
        $this->fail($r['status'], $method . ' ' . strtok($path, '?'));
    }

    private function fail(int $status, string $what): never
    {
        if ($status === 401) {
            throw ApiError::sessionExpired();
        }
        error_log("HPanel upstream {$what}: HTTP {$status}");
        throw ApiError::upstream();
    }

    private static function link(array $json, string $field = 'link'): string
    {
        $link = $json['data'][$field] ?? null;
        if (is_string($link) && str_starts_with($link, 'https://')) {
            return $link;
        }
        throw ApiError::upstream();
    }

    private static function str(mixed $v): ?string
    {
        return is_string($v) && $v !== '' ? $v : null;
    }

    /** Mensagem de recusa da Hostinger, saneada para exibição. */
    private static function reason(?array $json): ?string
    {
        $msg = is_array($json) ? ($json['message'] ?? $json['error']['message'] ?? null) : null;
        if (!is_string($msg)) {
            return null;
        }
        $msg = trim(preg_replace('/\s+/u', ' ', $msg) ?? '');
        return $msg !== '' && mb_strlen($msg) <= 200 ? $msg : null;
    }

    private static function accountPath(string $username): string
    {
        return '/api/wh-api/api/hapi/v1/accounts/' . rawurlencode($username);
    }

    private static function dbPath(string $username, ?string $db = null): string
    {
        return self::accountPath($username) . '/databases' . ($db === null ? '' : '/' . rawurlencode($db));
    }

    private static function phpPath(string $username, string $domain): string
    {
        return self::accountPath($username) . '/vhosts/' . rawurlencode($domain) . '/php/version';
    }

    private static function gitPath(string $username, string $domain): string
    {
        return self::accountPath($username) . '/vhosts/' . rawurlencode($domain) . '/git-repos';
    }

    private static function cronPath(string $username): string
    {
        return self::accountPath($username) . '/cron-jobs';
    }

    /** @return list<string> */
    private static function scope(string $username, string $domain, int $orderId): array
    {
        return ["x-hpanel-order-id: {$orderId}", "x-hpanel-username: {$username}", "x-hpanel-domain: {$domain}"];
    }
}
