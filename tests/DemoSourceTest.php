<?php

declare(strict_types=1);

namespace HPanel\Tests;

use HPanel\ApiError;
use HPanel\Config;
use HPanel\Context;
use HPanel\DemoSource;
use HPanel\RateLimit;
use HPanel\Session;
use HPanel\SessionStore;
use HPanel\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;
use HPanel\Tests\Support\TempDir;

final class DemoSourceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = TempDir::make('hpanel-demo', 'sessions', 'rl');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*/*') ?: []);
        array_map('rmdir', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    public function testFourFictitiousServersWithExampleDomainsOnly(): void
    {
        $servers = (new DemoSource())->servers();
        self::assertCount(4, $servers);
        self::assertSame([900001, 900002, 900003, 900004], array_column($servers, 'orderId'));
        foreach ($servers as $server) {
            self::assertNotEmpty($server['websites']);
            self::assertStringEndsWith('.example', $server['server']['hostname']);
            foreach ($server['websites'] as $site) {
                self::assertStringEndsWith('.example', $site['domain']);
            }
        }
    }

    public function testReadsReturnFixturesPerServer(): void
    {
        $demo = new DemoSource();
        $account = $demo->account('u900001', 'aurora.example', 900001);
        $disk = $account['usage']['storage'];
        self::assertGreaterThanOrEqual(0.9, $disk['value'] / $disk['limit'], 'servidor 1 com disco em nível crítico');
        self::assertStringStartsWith('203.0.113.', $account['ip']);
        $all = $demo->databases('u900001', 'aurora.example', 900001, false);
        self::assertContains(null, array_column($all, 'domain'), 'demo tem banco sem site vinculado');
        self::assertSame(['u900001_wp'], array_column($demo->databases('u900001', 'aurora.example', 900001, true), 'name'));
        self::assertSame('%', $demo->remoteConnections('u900003', 'nordic-tech.example', 900003)[0]['ip']);
        self::assertSame('8.2', $demo->phpVersion('u900001', 'aurora.example', 900001)['current']);
        self::assertStringStartsWith('ssh-rsa ', (string) $demo->gitKey('u900001', 'aurora.example', 900001));
        self::assertCount(2, $demo->gitRepos('u900001', 'aurora.example', 900001));
        self::assertSame([], $demo->gitRepos('u900002', 'pet-feliz.example', 900002));
        self::assertStringContainsString('Deployment', $demo->gitRepoOutput('u900001', 'aurora.example', 900001, 611001));
    }

    public function testDemoMetricsAreDeterministicWithinLimits(): void
    {
        $demo = new DemoSource();
        $a = $demo->metrics('u900001', 'aurora.example', 900001, 1440, 20);
        self::assertSame($a, $demo->metrics('u900001', 'aurora.example', 900001, 1440, 20));
        self::assertSame(['cpu', 'memory', 'ep', 'nproc', 'io', 'iops'], array_keys($a));
        foreach ($a as $s) {
            self::assertCount(73, $s['points']);
            foreach ($s['points'] as [, $usage]) {
                self::assertLessThanOrEqual($s['limit'], $usage);
            }
        }
        self::assertFalse($demo->malware('u900001', 'aurora.example', 900001)['compromised'] > 0);
        self::assertGreaterThan(0, $demo->malware('u900002', 'pet-feliz.example', 900002)['compromised']);
    }

    public function testDemoCronJobsHaveIdsAndOutputs(): void
    {
        $demo = new DemoSource();
        $jobs = $demo->cronJobs('u900001', 'aurora.example', 900001);
        self::assertCount(4, $jobs);
        self::assertSame(['id', 'time', 'command', 'status', 'lastRunAt'], array_keys($jobs[0]));
        self::assertStringContainsString('ERROR 500', $demo->cronJobOutput('u900001', 'aurora.example', 900001, 'DemoCron04'));
        self::assertSame('', $demo->cronJobOutput('u900001', 'aurora.example', 900001, 'DemoCron01'));
        self::assertSame([], $demo->cronJobs('u900004', 'cafe.example', 900004));
    }

    public function testDemoListsSharedAccountsWithExampleEmails(): void
    {
        $access = (new DemoSource())->accountAccess();
        self::assertNull($access['managing']);
        self::assertNotEmpty($access['accesses']);
        foreach ($access['accesses'] as $a) {
            self::assertStringEndsWith('.example', $a['email']);
            self::assertGreaterThan(0, $a['services']);
        }
    }

    public function testUnknownServerIsNotFound(): void
    {
        $this->expectExceptionObject(ApiError::notFound('Servidor não encontrado nesta conta.'));
        (new DemoSource())->account('x', 'x.example', 123);
    }

    public function testDemoDomainsComeFromFixturesAndServers(): void
    {
        $demo = new DemoSource();
        $hosted = $demo->hostedDomains();
        self::assertContains(['domain' => 'loja.aurora.example', 'type' => 'addon', 'orderId' => 900001, 'isSubdomain' => true, 'enabled' => true], $hosted);
        self::assertContains('marca-nova.example', array_column($demo->registeredDomains(), 'domain'));
        self::assertNotContains('marca-nova.example', array_column($hosted, 'domain'), 'demo tem domínio registrado sem site');
        self::assertSame('hostinger-verification=demo-0f3c9a', $demo->verifyDomain('outra-conta.example')['txt']);
        self::assertNull($demo->verifyDomain('marca-nova.example')['txt']);
    }

    public function testDemoAssistantStreamsAFictitiousReplyAboutTheSite(): void
    {
        foreach ([['aurora.example', '**aurora.example**'], [null, 'a sua conta']] as [$domain, $expected]) {
            $events = [];
            (new DemoSource())->assistant('Por que está lento?', $domain, static function (array $e) use (&$events): void {
                $events[] = $e;
            });
            $done = array_pop($events);
            self::assertSame('done', $done['type']);
            self::assertStringContainsString("Sobre {$expected},", $done['text']);
            $texts = array_filter($events, static fn(array $e): bool => $e['type'] === 'text');
            self::assertGreaterThan(1, count($texts), 'resposta chega em vários trechos');
            self::assertSame($done['text'], implode('', array_column($texts, 'text')));
        }
    }

    /** @return iterable<string, array{\Closure(DemoSource): mixed}> */
    public static function blocked(): iterable
    {
        yield 'create database' => [static fn(DemoSource $d) => $d->createDatabase('u900001', 'aurora.example', 900001, 'u900001_novo', 'u900001_novo', 'Senha123')];
        yield 'delete database' => [static fn(DemoSource $d) => $d->deleteDatabase('u900001', 'aurora.example', 900001, 'u900001_wp')];
        yield 'database password' => [static fn(DemoSource $d) => $d->changeDatabasePassword('u900001', 'aurora.example', 900001, 'u900001_wp', 'Senha123')];
        yield 'database permissions' => [static fn(DemoSource $d) => $d->setDatabasePermissions('u900001', 'aurora.example', 900001, 'u900001_wp', ['Select'])];
        yield 'repair database' => [static fn(DemoSource $d) => $d->repairDatabase('u900001', 'aurora.example', 900001, 'u900001_wp')];
        yield 'database site' => [static fn(DemoSource $d) => $d->setDatabaseSite('u900001', 'aurora.example', 900001, 'u900001_wp', 'cafe-do-porto.example')];
        yield 'add remote' => [static fn(DemoSource $d) => $d->addRemoteConnection('u900001', 'aurora.example', 900001, 'u900001_wp', '203.0.113.9')];
        yield 'delete remote' => [static fn(DemoSource $d) => $d->deleteRemoteConnection('u900001', 'aurora.example', 900001, 'u900001_relat', '198.51.100.23')];
        yield 'phpMyAdmin' => [static fn(DemoSource $d) => $d->phpMyAdminLink('u900001', 'u900001_wp', 'aurora.example', 900001)];
        yield 'file browser' => [static fn(DemoSource $d) => $d->fileBrowserLink('u900001', 'aurora.example', 900001)];
        yield 'root file browser' => [static fn(DemoSource $d) => $d->rootFileBrowserLink('u900001', 'aurora.example', 900001)];
        yield 'set PHP' => [static fn(DemoSource $d) => $d->setPhpVersion('u900001', 'aurora.example', 900001, '8.3')];
        yield 'create key' => [static fn(DemoSource $d) => $d->createGitKey('u900001', 'aurora.example', 900001)];
        yield 'delete key' => [static fn(DemoSource $d) => $d->deleteGitKey('u900001', 'aurora.example', 900001)];
        yield 'create repo' => [static fn(DemoSource $d) => $d->createGitRepo('u900001', 'aurora.example', 900001, 'git@github.com:a/b.git', 'main', '')];
        yield 'delete repo' => [static fn(DemoSource $d) => $d->deleteGitRepo('u900001', 'aurora.example', 900001, 611001)];
        yield 'deploy repo' => [static fn(DemoSource $d) => $d->deployGitRepo('u900001', 'aurora.example', 900001, 611001)];
        yield 'create cron' => [static fn(DemoSource $d) => $d->createCronJob('u900001', 'aurora.example', 900001, '0 0 * * *', 'echo oi')];
        yield 'delete cron' => [static fn(DemoSource $d) => $d->deleteCronJob('u900001', 'aurora.example', 900001, 'DemoCron01')];
        yield 'run cron' => [static fn(DemoSource $d) => $d->runCronJob('u900001', 'aurora.example', 900001, 'DemoCron01')];
        yield 'create website' => [static fn(DemoSource $d) => $d->createWebsite(900001, 'marca-nova.example')];
        yield 'save dns' => [static fn(DemoSource $d) => $d->saveDnsRecords('aurora.example', 'www', 'A', 3600, ['203.0.113.10'], false)];
        yield 'manage account' => [static fn(DemoSource $d) => $d->manageAccount(700001)];
        yield 'exit managed account' => [static fn(DemoSource $d) => $d->exitManagedAccount()];
        yield 'delete dns' => [static fn(DemoSource $d) => $d->deleteDnsRecords('aurora.example', 'www', 'A')];
    }

    /** @dataProvider blocked */
    public function testLinksAndMutationsAreForbidden(\Closure $call): void
    {
        $this->expectExceptionObject(ApiError::forbidden('Indisponível no modo demonstração.'));
        $call(new DemoSource());
    }

    public function testDemoSessionUsesDemoSourceWithoutNetwork(): void
    {
        [$ctx, $http] = $this->demoContext();
        self::assertInstanceOf(DemoSource::class, $ctx->source());
        self::assertSame(['orderId' => 900002, 'domain' => 'pet-feliz.example', 'username' => 'u900002'], $ctx->catalog->site(900002, 'pet-feliz.example'));
        self::assertSame(102400, $ctx->catalog->account(900002)['value']['usage']['storage']['limit']);
        self::assertSame([], $http->calls);
    }

    public function testFreshTokenIsForbiddenInDemo(): void
    {
        [$ctx] = $this->demoContext();
        $this->expectExceptionObject(ApiError::forbidden('Indisponível no modo demonstração.'));
        $ctx->freshToken();
    }

    /** @return array{0: Context, 1: FakeTransport} */
    private function demoContext(): array
    {
        $secret = random_bytes(32);
        $store = new SessionStore($this->dir . '/sessions', $secret);
        $session = new Session($store, null, '/', false, static function (): void {}, static fn() => 1000);
        $session->start(['demo' => true]);
        $http = new FakeTransport([]);
        $ctx = new Context(Config::fromArray(['app_secret' => bin2hex($secret)], $this->dir), $session, $http, new RateLimit($this->dir . '/rl', $secret), static fn() => 1000);
        return [$ctx, $http];
    }
}
