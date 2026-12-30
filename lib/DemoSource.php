<?php

declare(strict_types=1);

namespace HPanel;

/** Dados fictícios (lib/demo/fixtures.json) para o modo demonstração. Nunca acessa a rede. */
final class DemoSource implements DataSource
{
    public const BLOCKED = 'Indisponível no modo demonstração.';

    /** limite, uso típico (fração do limite), pico (fração) por série LVE. */
    private const METRIC_SHAPES = [
        'cpu' => [100, 0.08, 0.7],
        'memory' => [4096, 0.12, 0.55],
        'ep' => [50, 0.1, 0.6],
        'nproc' => [100, 0.08, 0.5],
        'io' => [20480, 0.01, 0.4],
        'iops' => [1024, 0.02, 0.35],
    ];

    private array $fx;

    /** @param int $typingDelayMs pausa entre os trechos da resposta fictícia do assistente (simula a digitação) */
    public function __construct(private int $typingDelayMs = 0)
    {
        $json = file_get_contents(__DIR__ . '/demo/fixtures.json');
        $this->fx = json_decode($json === false ? '' : $json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function servers(): array
    {
        return $this->fx['servers'];
    }

    public function account(string $username, string $domain, int $orderId): array
    {
        return $this->fx['accounts'][(string) $orderId] ?? throw ApiError::notFound('Servidor não encontrado nesta conta.');
    }

    public function accountAccess(): array
    {
        return ['managing' => null, 'accesses' => $this->fx['accountAccess']];
    }

    public function manageAccount(int $accessId): ?array
    {
        throw self::blocked();
    }

    public function exitManagedAccount(): ?array
    {
        throw self::blocked();
    }

    public function databases(string $username, string $domain, int $orderId, bool $onlyDomain): array
    {
        $all = $this->fx['databases'][(string) $orderId] ?? throw ApiError::notFound('Servidor não encontrado nesta conta.');
        return $onlyDomain ? array_values(array_filter($all, static fn(array $db): bool => $db['domain'] === $domain)) : $all;
    }

    public function createDatabase(string $username, string $domain, int $orderId, string $name, string $user, #[\SensitiveParameter] string $password): void
    {
        throw self::blocked();
    }

    public function deleteDatabase(string $username, string $domain, int $orderId, string $db): void
    {
        throw self::blocked();
    }

    public function changeDatabasePassword(string $username, string $domain, int $orderId, string $db, #[\SensitiveParameter] string $password): void
    {
        throw self::blocked();
    }

    public function setDatabasePermissions(string $username, string $domain, int $orderId, string $db, array $granted): void
    {
        throw self::blocked();
    }

    public function repairDatabase(string $username, string $domain, int $orderId, string $db): void
    {
        throw self::blocked();
    }

    public function setDatabaseSite(string $username, string $domain, int $orderId, string $db, string $site): void
    {
        throw self::blocked();
    }

    public function remoteConnections(string $username, string $domain, int $orderId): array
    {
        return $this->fx['remoteMysql'][(string) $orderId] ?? [];
    }

    public function addRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void
    {
        throw self::blocked();
    }

    public function deleteRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void
    {
        throw self::blocked();
    }

    public function phpMyAdminLink(string $username, string $db, string $domain, int $orderId): string
    {
        throw self::blocked();
    }

    public function fileBrowserLink(string $username, string $domain, int $orderId): string
    {
        throw self::blocked();
    }

    public function rootFileBrowserLink(string $username, string $domain, int $orderId): string
    {
        throw self::blocked();
    }

    /** Séries sintéticas e determinísticas (mesma entrada, mesmo gráfico), com picos e alguns limites atingidos. */
    public function metrics(string $username, string $domain, int $orderId, int $rangeMinutes, int $stepMinutes): array
    {
        $this->account($username, $domain, $orderId);
        $step = max(1, $stepMinutes) * 60;
        $end = intdiv(time(), $step) * $step;
        $n = intdiv($rangeMinutes, max(1, $stepMinutes)) + 1;
        $series = [];
        foreach (self::METRIC_SHAPES as $key => [$limit, $base, $peak]) {
            $points = [];
            for ($i = 0; $i < $n; $i++) {
                $t = $end - ($n - 1 - $i) * $step;
                $seed = crc32("{$orderId}:{$key}:{$t}");
                $wave = 0.5 + 0.5 * sin($t / 21600 * M_PI); // ciclo diário
                $value = $limit * ($base * (0.6 + 0.8 * $wave) + (($seed % 100) / 100) * $base * 0.6);
                $fault = $seed % 401 === 0;
                if ($fault || $seed % 23 === 0) {
                    $value = $limit * ($fault ? 1 : $peak);
                }
                $points[] = [$t, round(min($value, $limit), 1), $fault ? 1 + $seed % 3 : 0];
            }
            $series[$key] = ['limit' => (float) $limit, 'points' => $points];
        }
        return $series;
    }

    public function malware(string $username, string $domain, int $orderId): array
    {
        return $this->fx['malware'][(string) $orderId] ?? throw ApiError::notFound('Servidor não encontrado nesta conta.');
    }

    public function cronJobs(string $username, string $domain, int $orderId): array
    {
        return $this->fx['cronJobs'][(string) $orderId] ?? [];
    }

    public function createCronJob(string $username, string $domain, int $orderId, string $time, string $command): void
    {
        throw self::blocked();
    }

    public function deleteCronJob(string $username, string $domain, int $orderId, string $id): void
    {
        throw self::blocked();
    }

    public function runCronJob(string $username, string $domain, int $orderId, string $id): void
    {
        throw self::blocked();
    }

    public function cronJobOutput(string $username, string $domain, int $orderId, string $id): string
    {
        return $this->fx['cronOutput'][$id] ?? '';
    }

    public function phpVersion(string $username, string $domain, int $orderId): array
    {
        return $this->fx['phpVersion'];
    }

    public function setPhpVersion(string $username, string $domain, int $orderId, string $version): void
    {
        throw self::blocked();
    }

    public function gitRepos(string $username, string $domain, int $orderId): array
    {
        return $this->fx['gitRepos'][$domain] ?? [];
    }

    public function createGitRepo(string $username, string $domain, int $orderId, string $repository, string $branch, string $directory): void
    {
        throw self::blocked();
    }

    public function deleteGitRepo(string $username, string $domain, int $orderId, int $repoId): void
    {
        throw self::blocked();
    }

    public function deployGitRepo(string $username, string $domain, int $orderId, int $repoId): void
    {
        throw self::blocked();
    }

    public function gitRepoOutput(string $username, string $domain, int $orderId, int $repoId): string
    {
        return $this->fx['gitOutput'];
    }

    public function gitKey(string $username, string $domain, int $orderId): ?string
    {
        return $this->fx['gitKey'];
    }

    public function createGitKey(string $username, string $domain, int $orderId): string
    {
        throw self::blocked();
    }

    public function deleteGitKey(string $username, string $domain, int $orderId): void
    {
        throw self::blocked();
    }

    public function dnsZone(string $domain): array
    {
        return $this->fx['dnsZone'][$domain] ?? ['nameservers' => [], 'records' => []];
    }

    public function saveDnsRecords(string $domain, string $name, string $type, int $ttl, array $contents, bool $overwrite): void
    {
        throw self::blocked();
    }

    public function deleteDnsRecords(string $domain, string $name, string $type): void
    {
        throw self::blocked();
    }

    /** Resposta fictícia, em trechos de poucas palavras como a de verdade; nada vai para a Hostinger. */
    public function assistant(string $message, ?string $domain, callable $onEvent): void
    {
        $reply = $this->fx['assistant'];
        $text = str_replace('{contexto}', $domain === null ? 'a sua conta' : "**{$domain}**", $reply['text']);
        foreach ($reply['progress'] as $label) {
            $onEvent(['type' => 'progress', 'label' => $label]);
            $this->pause(4);
        }
        foreach ($reply['tools'] as $tool) {
            $onEvent(['type' => 'tool', 'name' => $tool]);
        }
        $words = preg_split('/(?<=\s)(?=\S)/u', $text) ?: [$text];
        foreach (array_chunk($words, 3) as $i => $chunk) {
            $onEvent(['type' => 'text', 'text' => implode('', $chunk), 'reset' => $i === 0]);
            $this->pause(1);
        }
        $onEvent(['type' => 'done', 'text' => $text, 'handoff' => false]);
    }

    public function registeredDomains(): array
    {
        return $this->fx['registeredDomains'];
    }

    /** Derivado dos sites dos servidores fictícios: subdomínios ficam como addon com `isSubdomain`. */
    public function hostedDomains(): array
    {
        $hosted = [];
        foreach ($this->fx['servers'] as $server) {
            foreach ($server['websites'] as $site) {
                $hosted[] = [
                    'domain' => $site['domain'],
                    'type' => $site['vhostType'] === 'main' ? 'main' : 'addon',
                    'orderId' => $server['orderId'],
                    'isSubdomain' => $site['vhostType'] === 'subdomain',
                    'enabled' => $site['status'] === 'enabled',
                ];
            }
        }
        return $hosted;
    }

    /** `outra-conta.example` simula um domínio de outra conta Hostinger (pede TXT). */
    public function verifyDomain(string $domain): array
    {
        $txt = $domain === 'outra-conta.example' ? 'hostinger-verification=demo-0f3c9a' : null;
        return ['domain' => $domain, 'accessible' => $txt === null, 'txt' => $txt];
    }

    public function createWebsite(int $orderId, string $domain): void
    {
        throw self::blocked();
    }

    public function websiteSetupStatus(int $orderId, string $domain): ?string
    {
        return null;
    }

    private function pause(int $steps): void
    {
        if ($this->typingDelayMs > 0) {
            usleep($steps * $this->typingDelayMs * 1000);
        }
    }

    public function vpsList(): array
    {
        return $this->fx['vps'];
    }

    public function vpsDataCenters(): array
    {
        return $this->fx['vpsDataCenters'];
    }

    public function vpsOverview(int $vpsId): array
    {
        $o = $this->fx['vpsOverview'][(string) $vpsId] ?? throw ApiError::notFound('VPS não encontrado nesta conta.');
        // 48 pontos de 30 min terminando agora, com um dia de trabalho desenhado por seno.
        $end = intdiv(time(), 1800) * 1800;
        $points = [];
        for ($i = 0; $i < 48; $i++) {
            $wave = 1 + sin($i / 6);
            $points[] = [$end - (47 - $i) * 1800, round(3 + 9 * $wave, 2), 900_000_000 + 120_000_000 * $wave, 200_000 + 900_000 * $wave, 100_000 + 300_000 * $wave];
        }
        $o['metrics'] = ['points' => $points, 'memoryTotal' => 4_294_967_296, 'uptime' => 1_234_567];
        return $o;
    }

    public function vpsPower(int $vpsId, string $action): void
    {
        throw self::blocked();
    }

    public function vpsConsoleLink(int $vpsId): string
    {
        throw self::blocked();
    }

    public function vpsSshKeys(int $vpsId): array
    {
        return $this->fx['vpsSshKeys'][(string) $vpsId] ?? [];
    }

    public function firewalls(): array
    {
        return $this->fx['firewalls'];
    }

    public function addVpsSshKey(int $vpsId, string $key): void
    {
        throw self::blocked();
    }

    public function deleteVpsSshKey(int $vpsId, string $key): void
    {
        throw self::blocked();
    }

    public function setVpsRootPassword(int $vpsId, #[\SensitiveParameter] string $password): void
    {
        throw self::blocked();
    }

    public function setVpsHostname(int $vpsId, string $hostname): void
    {
        throw self::blocked();
    }

    public function setVpsNameservers(int $vpsId, array $resolvers): void
    {
        throw self::blocked();
    }

    public function resetVpsFirewallConfig(int $vpsId): void
    {
        throw self::blocked();
    }

    public function resetVpsSsh(int $vpsId): void
    {
        throw self::blocked();
    }

    public function cleanVpsLogs(int $vpsId): void
    {
        throw self::blocked();
    }

    public function createFirewall(string $name): void
    {
        throw self::blocked();
    }

    public function renameFirewall(int $firewallId, string $name): void
    {
        throw self::blocked();
    }

    public function deleteFirewall(int $firewallId): void
    {
        throw self::blocked();
    }

    public function saveFirewallRule(int $firewallId, ?int $ruleId, array $rule): void
    {
        throw self::blocked();
    }

    public function deleteFirewallRule(int $firewallId, int $ruleId): void
    {
        throw self::blocked();
    }

    public function vpsFirewallAction(int $vpsId, int $firewallId, string $action): void
    {
        throw self::blocked();
    }

    public static function blocked(): ApiError
    {
        return ApiError::forbidden(self::BLOCKED);
    }
}
