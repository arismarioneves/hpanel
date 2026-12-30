<?php

declare(strict_types=1);

namespace HPanel;

/**
 * Fonte de dados do painel. Implementações lançam ApiError
 * (session_expired / upstream_unavailable) — nunca devolvem null para erro.
 */
interface DataSource
{
    /** @return list<array> recursos (servidores) com `websites` */
    public function servers(): array;

    public function account(string $username, string $domain, int $orderId): array;

    /**
     * Compartilhamento de conta, do lado de quem gerencia. `managing` = e-mail da conta cujos serviços estão sendo
     * gerenciados agora (null = a própria conta); `accesses` = contas que deram acesso a esta, prontas para gerenciar
     * (a Hostinger não as lista enquanto `managing` estiver ativo).
     * @return array{managing:?string, accesses:list<array{id:int, email:string, services:int}>}
     */
    public function accountAccess(): array;

    /**
     * Passa a gerenciar os serviços da conta do acesso `accessId`. A Hostinger emite um JWT novo e o anterior deixa
     * de valer: devolve o novo com a validade do cookie jwt_exp (null se o JWT não veio).
     * @return array{token:string, exp:?int}|null
     */
    public function manageAccount(int $accessId): ?array;

    /**
     * Volta para a própria conta; como em manageAccount, devolve o JWT novo.
     * @return array{token:string, exp:?int}|null
     */
    public function exitManagedAccount(): ?array;

    /**
     * Bancos MySQL. Com `onlyDomain`, só os vinculados ao site `domain`; sem, todos da conta.
     * `domain` de cada banco é o site vinculado (null = sem vínculo); `permissions` são os privilégios concedidos.
     * @return list<array{name:string, user:string, domain:?string, permissions:list<string>, createdAt:?string, diskUsageMb:float, maxSizeMb:float}>
     */
    public function databases(string $username, string $domain, int $orderId, bool $onlyDomain): array;

    /**
     * Cria o banco e o usuário MySQL (com todas as permissões nele), vinculados ao site `domain`.
     * `name` e `user` já incluem o prefixo `<username>_` da conta.
     */
    public function createDatabase(string $username, string $domain, int $orderId, string $name, string $user, string $password): void;

    /** Exclui o banco e o usuário dele. */
    public function deleteDatabase(string $username, string $domain, int $orderId, string $db): void;

    public function changeDatabasePassword(string $username, string $domain, int $orderId, string $db, string $password): void;

    /** @param list<string> $granted privilégios de Validate::DB_PRIVILEGES; os demais são revogados */
    public function setDatabasePermissions(string $username, string $domain, int $orderId, string $db, array $granted): void;

    /** Repara as tabelas do banco (mysqlcheck --repair). */
    public function repairDatabase(string $username, string $domain, int $orderId, string $db): void;

    /** Vincula o banco ao site `site` (um domínio da mesma conta). */
    public function setDatabaseSite(string $username, string $domain, int $orderId, string $db, string $site): void;

    /** @return list<array{db:string, user:string, ip:string}> ip `%` = qualquer host */
    public function remoteConnections(string $username, string $domain, int $orderId): array;

    public function addRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void;

    public function deleteRemoteConnection(string $username, string $domain, int $orderId, string $db, string $ip): void;

    public function phpMyAdminLink(string $username, string $db, string $domain, int $orderId): string;

    public function fileBrowserLink(string $username, string $domain, int $orderId): string;

    /** Gerenciador de arquivos na raiz da conta (todos os sites do servidor). */
    public function rootFileBrowserLink(string $username, string $domain, int $orderId): string;

    /**
     * Séries LVE do servidor (chaves de HostingerSource::METRICS presentes na resposta).
     * @return array<string, array{limit:float, points:list<array{0:int,1:float,2:int}>}> pontos = [unix, uso, faults]
     */
    public function metrics(string $username, string $domain, int $orderId, int $rangeMinutes, int $stepMinutes): array;

    /** @return array{protection:bool, status:?string, scanStatus:?string, lastScanEnd:?string, compromised:int, malicious:int} */
    public function malware(string $username, string $domain, int $orderId): array;

    /**
     * `status`: running | idle | never_ran | null (desconhecido); `lastRunAt`: ISO 8601 da última execução.
     * @return list<array{id:string, time:string, command:string, status:?string, lastRunAt:?string}> id = pwkey da Hostinger
     */
    public function cronJobs(string $username, string $domain, int $orderId): array;

    /** Executa a tarefa agora, fora do horário; já em execução → ApiError `conflict`. */
    public function runCronJob(string $username, string $domain, int $orderId, string $id): void;

    /** `time` = expressão de 5 campos (`0 0 * * *`). */
    public function createCronJob(string $username, string $domain, int $orderId, string $time, string $command): void;

    public function deleteCronJob(string $username, string $domain, int $orderId, string $id): void;

    /** Saída da última execução. */
    public function cronJobOutput(string $username, string $domain, int $orderId, string $id): string;

    /** @return array{current:?string, currentFull:?string, versions:list<array{version:string,label:string}>} */
    public function phpVersion(string $username, string $domain, int $orderId): array;

    public function setPhpVersion(string $username, string $domain, int $orderId, string $version): void;

    /** @return list<array{id:int, repoUrl:string, branch:string, installPath:string, webhookUrl:?string, webhookProvider:?string, webhookSetupUrl:?string}> */
    public function gitRepos(string $username, string $domain, int $orderId): array;

    public function createGitRepo(string $username, string $domain, int $orderId, string $repository, string $branch, string $directory): void;

    public function deleteGitRepo(string $username, string $domain, int $orderId, int $repoId): void;

    /** Dispara o deploy (git pull) do repositório. */
    public function deployGitRepo(string $username, string $domain, int $orderId, int $repoId): void;

    /** Saída do último deploy. */
    public function gitRepoOutput(string $username, string $domain, int $orderId, int $repoId): string;

    public function gitKey(string $username, string $domain, int $orderId): ?string;

    public function createGitKey(string $username, string $domain, int $orderId): string;

    public function deleteGitKey(string $username, string $domain, int $orderId): void;

    /**
     * Zona DNS do domínio. Cada item é um conjunto `name`+`type` com um ou mais conteúdos.
     * @return array{nameservers:list<string>, records:list<array{name:string, type:string, ttl:int, contents:list<string>}>}
     */
    public function dnsZone(string $domain): array;

    /**
     * Grava o conjunto `name`+`type` com os conteúdos informados.
     * `overwrite` substitui o conjunto existente (edição); sem ele a Hostinger acrescenta (criação).
     * @param list<string> $contents
     */
    public function saveDnsRecords(string $domain, string $name, string $type, int $ttl, array $contents, bool $overwrite): void;

    /** Remove o conjunto `name`+`type` inteiro. */
    public function deleteDnsRecords(string $domain, string $name, string $type): void;

    /**
     * Pergunta ao assistente de IA da Hostinger (Kodee), no contexto do site `domain` (null = conta inteira).
     * `onEvent` recebe a resposta conforme ela chega:
     * `{type:'progress', label}` (etapa), `{type:'tool', name}` (ferramenta consultada),
     * `{type:'text', text, reset}` (trecho da resposta; `reset` descarta o texto anterior) e, por último,
     * `{type:'done', text:?string, handoff:bool}` (`text` = resposta completa; `handoff` = passou para atendimento humano).
     * @param callable(array): void $onEvent
     */
    public function assistant(string $message, ?string $domain, callable $onEvent): void;

    /**
     * Domínios registrados na Hostinger (o "pool" da conta): `kind` registered (comprado), free (grátis do plano)
     * ou transfer (em transferência); `status` como a Hostinger informa (active, pending_setup…); `expiresAt` = AAAA-MM-DD.
     * @return list<array{domain:string, kind:string, status:string, expiresAt:?string}>
     */
    public function registeredDomains(): array;

    /**
     * Domínios com site em algum servidor da conta (principal, addon ou estacionado), registrados ou não na Hostinger.
     * @return list<array{domain:string, type:string, orderId:int, isSubdomain:bool, enabled:bool}>
     */
    public function hostedDomains(): array;

    /**
     * Se o domínio pode receber um site desta conta. `txt` = valor do registro TXT que a Hostinger exige
     * quando o domínio pertence a outra conta Hostinger (null = não precisa).
     * @return array{domain:string, accessible:bool, txt:?string}
     */
    public function verifyDomain(string $domain): array;

    /** Cria um site vazio com o domínio no servidor; a Hostinger termina a configuração em segundo plano. */
    public function createWebsite(int $orderId, string $domain): void;

    /** Criação do site `domain` no servidor: pending | done | failed; null = nenhuma registrada. */
    public function websiteSetupStatus(int $orderId, string $domain): ?string;

    /** @return list<array> VPS da conta, normalizados */
    public function vpsList(): array;

    /** @return array<int, string> id do data center → "Cidade (PAÍS)" */
    public function vpsDataCenters(): array;

    /**
     * Indicadores da visão geral. Cada parte vem null quando a Hostinger não a entrega.
     * `metrics.points` = [unix, cpu %, memória em bytes, entrada em bytes, saída em bytes].
     * @return array{stats:?array, metrics:?array, backupDays:?int, malware:?bool}
     */
    public function vpsOverview(int $vpsId): array;

    /** @param 'start'|'stop'|'restart' $action */
    public function vpsPower(int $vpsId, string $action): void;

    /** Link temporário do console web (terminal do servidor no navegador). */
    public function vpsConsoleLink(int $vpsId): string;

    /** @return list<array{name:?string, key:string}> */
    public function vpsSshKeys(int $vpsId): array;

    public function addVpsSshKey(int $vpsId, string $key): void;

    public function deleteVpsSshKey(int $vpsId, string $key): void;

    public function setVpsRootPassword(int $vpsId, #[\SensitiveParameter] string $password): void;

    public function setVpsHostname(int $vpsId, string $hostname): void;

    /** @param array{ns1:string, ns2?:string} $resolvers */
    public function setVpsNameservers(int $vpsId, array $resolvers): void;

    /** Volta o firewall de dentro do servidor (iptables/ufw) ao padrão. */
    public function resetVpsFirewallConfig(int $vpsId): void;

    public function resetVpsSsh(int $vpsId): void;

    public function cleanVpsLogs(int $vpsId): void;

    /**
     * Firewalls da conta (cada um pode ser ativado em qualquer VPS dela).
     * @return list<array{id:int, name:string, synced:bool, vpsCount:int, rules:list<array{id:int, action:string, protocol:string, port:string, source:string, sourceDetail:string}>}>
     */
    public function firewalls(): array;

    public function createFirewall(string $name): void;

    public function renameFirewall(int $firewallId, string $name): void;

    public function deleteFirewall(int $firewallId): void;

    /**
     * Cria a regra (`$ruleId` null) ou altera a existente.
     * @param array{action:string, protocol:string, port:string, source:string, sourceDetail:string} $rule
     */
    public function saveFirewallRule(int $firewallId, ?int $ruleId, array $rule): void;

    public function deleteFirewallRule(int $firewallId, int $ruleId): void;

    /** @param 'activate'|'deactivate'|'sync' $action */
    public function vpsFirewallAction(int $vpsId, int $firewallId, string $action): void;
}
