<?php

declare(strict_types=1);

namespace HPanel\Tests;

use HPanel\ApiError;
use HPanel\HostingerSource;
use HPanel\Tests\Support\FakeTransport;
use HPanel\Tests\Support\TestJwt;
use PHPUnit\Framework\TestCase;

final class HostingerSourceTest extends TestCase
{
    private static function ok(array $json): array
    {
        return ['status' => 200, 'body' => json_encode($json)];
    }

    private static function page(int $n, int $from = 0): array
    {
        $r = [];
        for ($i = 0; $i < $n; $i++) {
            $r[] = ['orderId' => $from + $i];
        }
        return self::ok(['data' => ['resources' => $r]]);
    }

    public function testServersFollowsPaginationUntilShortPage(): void
    {
        $http = new FakeTransport([self::page(25), self::page(3, 25)]);
        $servers = (new HostingerSource($http, 'TOKEN', 'GA'))->servers();

        self::assertCount(28, $servers);
        self::assertCount(2, $http->calls);
        self::assertStringContainsString('page=2', $http->calls[1]['url']);
        self::assertStringContainsString('gaid=GA', $http->calls[1]['url']);
        self::assertSame('jwt=TOKEN; language=pt_BR', $http->calls[0]['cookie']);
    }

    public function test401MeansSessionExpired(): void
    {
        $this->expectExceptionObject(ApiError::sessionExpired());
        (new HostingerSource(new FakeTransport([['status' => 401]]), 't', ''))->servers();
    }

    public function testServerErrorsAndNetworkFailuresAreUpstream(): void
    {
        foreach ([['status' => 500, 'body' => '{"message":"stack trace interno"}'], ['status' => 0], ['status' => 200, 'body' => '<html>']] as $resp) {
            try {
                (new HostingerSource(new FakeTransport([$resp]), 't', ''))->servers();
                self::fail('esperava ApiError');
            } catch (ApiError $e) {
                self::assertSame('upstream_unavailable', $e->errorCode);
                self::assertStringNotContainsString('stack', $e->getMessage());
            }
        }
    }

    public function testAccountScopedCallsSendScopeHeadersAndEncodePath(): void
    {
        $http = new FakeTransport([self::ok(['data' => ['link' => 'https://fm.example/x']])]);
        $link = (new HostingerSource($http, 't', ''))->fileBrowserLink('u123', 'loja.com', 42);

        self::assertSame('https://fm.example/x', $link);
        self::assertContains('x-hpanel-order-id: 42', $http->calls[0]['headers']);
        self::assertContains('x-hpanel-username: u123', $http->calls[0]['headers']);
        self::assertContains('x-hpanel-domain: loja.com', $http->calls[0]['headers']);
        self::assertStringContainsString('vhost=loja.com', $http->calls[0]['url']);
    }

    public function testLinkMustBeHttps(): void
    {
        $this->expectExceptionObject(ApiError::upstream());
        (new HostingerSource(new FakeTransport([self::ok(['data' => ['link' => 'javascript:alert(1)']])]), 't', ''))
            ->fileBrowserLink('u', 'd.com', 1);
    }

    public function testRootFileBrowserLinkOmitsVhost(): void
    {
        $http = new FakeTransport([self::ok(['data' => ['link' => 'https://fm.example/root']])]);
        $link = (new HostingerSource($http, 't', ''))->rootFileBrowserLink('u123', 'loja.com', 42);

        self::assertSame('https://fm.example/root', $link);
        self::assertStringNotContainsString('vhost=', $http->calls[0]['url']);
    }

    public function testMetricsKeepsKnownSeriesAsCompactPoints(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            'cpu' => ['limit' => 100, 'label' => 'CPU', 'datapoints' => [
                ['timestamp' => 1000, 'usage' => 3, 'faults' => 0],
                ['timestamp' => 2200, 'usage' => 100, 'faults' => 2],
                'lixo',
            ]],
            'memory' => ['limit' => 12288, 'datapoints' => [['timestamp' => 1000, 'usage' => 646.5]]],
            'novaSerie' => ['limit' => 1, 'datapoints' => []],
            'iops' => ['limit' => 3072],
        ]])]);
        $series = (new HostingerSource($http, 't', ''))->metrics('u1', 'd.com', 7, 1440, 20);

        self::assertStringContainsString('/metrics/lve?rangeMinutes=1440&stepSizeMinutes=20', $http->calls[0]['url']);
        self::assertSame(['cpu', 'memory'], array_keys($series));
        self::assertSame(['limit' => 100.0, 'points' => [[1000, 3.0, 0], [2200, 100.0, 2]]], $series['cpu']);
        self::assertSame([[1000, 646.5, 0]], $series['memory']['points']);
    }

    public function testMetricsDropsTrailingBucketThatIsZeroEverywhere(): void
    {
        $pts = static fn(array $u) => array_map(static fn($v, $i) => ['timestamp' => $i, 'usage' => $v], $u, array_keys($u));
        $http = new FakeTransport([self::ok(['data' => [
            'cpu' => ['limit' => 100, 'datapoints' => $pts([2, 0, 0])],
            'memory' => ['limit' => 10, 'datapoints' => $pts([5, 4, 0])],
        ]])]);
        $series = (new HostingerSource($http, 't', ''))->metrics('u1', 'd.com', 7, 60, 1);

        self::assertSame([[0, 2.0, 0], [1, 0.0, 0]], $series['cpu']['points'], 'zero real no meio é mantido');
        self::assertCount(2, $series['memory']['points']);
    }

    public function testMalwarePrefersNonRemediatedCounts(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            'activeProtection' => 'enabled', 'lastReportedStatus' => 'good', 'scanStatus' => 'running',
            'lastScanEnd' => '2026-10-09T04:51:02Z', 'compromised' => 3, 'compromisedNonRemediated' => 0, 'malicious' => 1,
        ]])]);
        $m = (new HostingerSource($http, 't', ''))->malware('u1', 'd.com', 7);

        self::assertTrue($m['protection']);
        self::assertSame(0, $m['compromised']);
        self::assertSame(1, $m['malicious']);
        self::assertSame('running', $m['scanStatus']);
    }

    public function testCronJobsExposePwkeyAsIdRunStatusAndDropMalformedRows(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            ['pwkey' => 'EfMQFV8kc7', 'username' => 'u1', 'time' => '0 0 * * *', 'command' => 'wget -O /dev/null https://a.com', 'status' => 'idle', 'lastRunAt' => '2026-12-04T00:00:06+00:00'],
            ['pwkey' => 'novaTarefa', 'time' => '5 * * * *', 'command' => 'x', 'status' => 'unknown', 'lastRunAt' => null],
            ['time' => '0 0 * * *', 'command' => 'sem pwkey não dá para excluir'],
            ['pwkey' => 'x', 'time' => null, 'command' => 'x'],
        ]])]);
        self::assertSame(
            [
                ['id' => 'EfMQFV8kc7', 'time' => '0 0 * * *', 'command' => 'wget -O /dev/null https://a.com', 'status' => 'idle', 'lastRunAt' => '2026-12-04T00:00:06+00:00'],
                ['id' => 'novaTarefa', 'time' => '5 * * * *', 'command' => 'x', 'status' => null, 'lastRunAt' => null],
            ],
            (new HostingerSource($http, 't', ''))->cronJobs('u1', 'd.com', 7)
        );
    }

    public function testRunCronJobPostsToRunAndConflictMeansAlreadyRunning(): void
    {
        $http = new FakeTransport([['status' => 202, 'body' => ''], ['status' => 409, 'body' => '{"message":"Cron job is already running"}']]);
        $source = new HostingerSource($http, 't', '');
        $source->runCronJob('u1', 'd.com', 7, 'EfMQFV8kc7');

        self::assertSame('POST', $http->calls[0]['method']);
        self::assertStringContainsString('/accounts/u1/cron-jobs/EfMQFV8kc7/run?', $http->calls[0]['url']);
        self::assertContains('x-hpanel-order-id: 7', $http->calls[0]['headers']);
        $this->expectExceptionObject(ApiError::conflict('Esta tarefa já está em execução.'));
        $source->runCronJob('u1', 'd.com', 7, 'EfMQFV8kc7');
    }

    public function testRegisteredDomainsMapKindsAndDropUnknownResources(): void
    {
        $http = new FakeTransport([self::ok(['status' => 200, 'success' => true, 'data' => [
            ['resource_type' => 'domain', 'status' => 'active', 'title' => 'Loja.com.br', 'expires_at' => '2028-08-10 14:46:55'],
            ['resource_type' => 'free_domain', 'status' => 'pending_setup', 'title' => 'gratis.com', 'expires_at' => null],
            ['resource_type' => 'domain_transfer', 'status' => 'pending_setup', 'title' => 'vindo.com'],
            ['resource_type' => 'hosting', 'status' => 'active', 'title' => 'nao-e-dominio'],
            ['resource_type' => 'domain', 'status' => 'active', 'title' => ''],
        ]])]);
        self::assertSame([
            ['domain' => 'loja.com.br', 'kind' => 'registered', 'status' => 'active', 'expiresAt' => '2028-08-10'],
            ['domain' => 'gratis.com', 'kind' => 'free', 'status' => 'pending_setup', 'expiresAt' => null],
            ['domain' => 'vindo.com', 'kind' => 'transfer', 'status' => 'pending_setup', 'expiresAt' => null],
        ], (new HostingerSource($http, 't', ''))->registeredDomains());
        self::assertStringContainsString('/api/domains/api/direct/resources/pro?', $http->calls[0]['url']);
    }

    public function testHostedDomainsKeepSitesAndFlagSubdomains(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            ['vhost' => 'a.com', 'type' => 'main', 'orderId' => 7, 'isSubdomain' => false, 'isEnabled' => true],
            ['vhost' => 'ead.a.com', 'type' => 'addon', 'orderId' => 7, 'isSubdomain' => true, 'isEnabled' => false],
            ['vhost' => 'b.com', 'type' => 'builder', 'orderId' => 7],
            ['vhost' => 'c.com', 'type' => 'parked', 'orderId' => '7'],
        ]])]);
        self::assertSame([
            ['domain' => 'a.com', 'type' => 'main', 'orderId' => 7, 'isSubdomain' => false, 'enabled' => true],
            ['domain' => 'ead.a.com', 'type' => 'addon', 'orderId' => 7, 'isSubdomain' => true, 'enabled' => false],
        ], (new HostingerSource($http, 't', ''))->hostedDomains());
        self::assertStringContainsString('types%5B%5D=parked', $http->calls[0]['url']);
    }

    public function testVerifyDomainReportsTxtOnlyWhenRequired(): void
    {
        $http = new FakeTransport([
            self::ok(['data' => [['domain' => 'a.com', 'accessible' => true, 'txtToVerify' => '', 'error' => null]]]),
            self::ok(['data' => [['domain' => 'b.com', 'accessible' => false, 'txtToVerify' => 'hostinger=abc']]]),
            ['status' => 422, 'body' => '{"message":"The domain is invalid."}'],
        ]);
        $source = new HostingerSource($http, 't', '');
        self::assertSame(['domain' => 'a.com', 'accessible' => true, 'txt' => null], $source->verifyDomain('a.com'));
        self::assertSame(['domains' => ['a.com']], json_decode((string) $http->calls[0]['body'], true));
        self::assertSame(['domain' => 'b.com', 'accessible' => false, 'txt' => 'hostinger=abc'], $source->verifyDomain('b.com'));
        $this->expectExceptionObject(ApiError::invalid('The domain is invalid.'));
        $source->verifyDomain('x.invalido');
    }

    public function testCreateWebsitePostsDomainToOrderOnboardings(): void
    {
        $http = new FakeTransport([['status' => 201, 'body' => '{}'], ['status' => 409, 'body' => '{}'], ['status' => 422, 'body' => '{}']]);
        $source = new HostingerSource($http, 't', '');
        $source->createWebsite(72737945, 'novo.com.br');
        self::assertSame('POST', $http->calls[0]['method']);
        self::assertStringContainsString('/api/wh-api/api/hapi/v1/orders/72737945/onboardings?', $http->calls[0]['url']);
        self::assertSame(['domain' => 'novo.com.br'], json_decode((string) $http->calls[0]['body'], true));

        foreach (['conflict', 'invalid_input'] as $code) {
            try {
                $source->createWebsite(72737945, 'novo.com.br');
                self::fail('esperava ApiError');
            } catch (ApiError $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testWebsiteSetupStatusMapsHostingerStatuses(): void
    {
        $list = static fn(string $status): array => self::ok(['data' => [
            ['domain' => 'outro.com', 'status' => 'failed'],
            ['domain' => 'novo.com', 'status' => $status],
        ]]);
        $http = new FakeTransport([$list('failed:timeout'), $list('cancelled'), $list('activated'), $list('completed'), $list('in_progress'), self::ok(['data' => []])]);
        $source = new HostingerSource($http, 't', '');
        foreach (['failed', 'failed', 'done', 'done', 'pending', null] as $expected) {
            self::assertSame($expected, $source->websiteSetupStatus(7, 'novo.com'));
        }
        self::assertStringContainsString('/hapi/v1/onboardings?orderId=7&domain=novo.com', $http->calls[0]['url']);
    }

    public function testCreateCronJobPostsTimeAndCommand(): void
    {
        $http = new FakeTransport([['status' => 201, 'body' => '{"data":[]}']]);
        (new HostingerSource($http, 't', ''))->createCronJob('u1', 'd.com', 7, '0 0 * * *', '/usr/bin/php /home/u1/public_html/x.php');

        self::assertSame('POST', $http->calls[0]['method']);
        self::assertStringContainsString('/accounts/u1/cron-jobs?', $http->calls[0]['url']);
        self::assertSame(['time' => '0 0 * * *', 'command' => '/usr/bin/php /home/u1/public_html/x.php'], json_decode((string) $http->calls[0]['body'], true));
    }

    public function testCreateCronJobSurfacesTheRefusalFromHostinger(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"The time format is invalid."}']]);
        $this->expectExceptionObject(ApiError::invalid('The time format is invalid.'));
        (new HostingerSource($http, 't', ''))->createCronJob('u1', 'd.com', 7, '99 * * * *', 'x');
    }

    public function testCreateDatabasePostsVhostNameUserAndPasswordWithScope(): void
    {
        $http = new FakeTransport([['status' => 201, 'body' => '']]);
        (new HostingerSource($http, 't', ''))->createDatabase('u1', 'loja.com', 7, 'u1_loja', 'u1_lojaadm', 'Senha123');

        self::assertSame('POST', $http->calls[0]['method']);
        self::assertStringContainsString('/accounts/u1/databases?', $http->calls[0]['url']);
        self::assertContains('x-hpanel-domain: loja.com', $http->calls[0]['headers']);
        self::assertSame(
            ['vhost' => 'loja.com', 'name' => 'u1_loja', 'user' => 'u1_lojaadm', 'password' => 'Senha123'],
            json_decode((string) $http->calls[0]['body'], true),
        );
    }

    public function testCreateDatabaseSurfacesTheRefusalFromHostinger(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"Database already exists."}']]);
        $this->expectExceptionObject(ApiError::invalid('Database already exists.'));
        (new HostingerSource($http, 't', ''))->createDatabase('u1', 'loja.com', 7, 'u1_loja', 'u1_loja', 'Senha123');
    }

    public function testCreateDatabaseServerErrorIsUpstreamAndNeverEchoesThePassword(): void
    {
        foreach ([['status' => 500, 'body' => '{"message":"Senha123"}'], ['status' => 0]] as $resp) {
            try {
                (new HostingerSource(new FakeTransport([$resp]), 't', ''))->createDatabase('u1', 'loja.com', 7, 'u1_a', 'u1_a', 'Senha123');
                self::fail('esperava ApiError');
            } catch (ApiError $e) {
                self::assertSame('upstream_unavailable', $e->errorCode);
                self::assertStringNotContainsString('Senha123', $e->getMessage());
            }
        }
    }

    public function testDatabasesOfASiteUseOnlyAssignedAndNormalizeRows(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            'resources' => [
                ['name' => 'u1_loja', 'user' => 'u1_adm', 'vhost' => 'loja.com', 'permissions' => ['Select' => 1, 'Drop' => 0, 'Foo' => 1], 'createdAt' => '2024-03-18T11:57:24.000000Z', 'diskUsageMb' => 140, 'maxSizeMb' => 6144],
                ['user' => 'sem-nome'],
            ],
            'pagination' => ['page' => 1, 'totalPages' => 1],
        ]])]);
        $dbs = (new HostingerSource($http, 't', ''))->databases('u1', 'loja.com', 7, true);

        self::assertStringContainsString('/accounts/u1/databases?page=1&perPage=100&onlyAssigned=1&vhost=loja.com&', $http->calls[0]['url']);
        self::assertSame([[
            'name' => 'u1_loja', 'user' => 'u1_adm', 'domain' => 'loja.com', 'permissions' => ['Select'],
            'createdAt' => '2024-03-18T11:57:24.000000Z', 'diskUsageMb' => 140.0, 'maxSizeMb' => 6144.0,
        ]], $dbs);
    }

    public function testDatabasesOfTheAccountFollowPaginationAndKeepUnassigned(): void
    {
        $page = static fn(int $n, int $total, ?string $vhost) => self::ok(['data' => [
            'resources' => [['name' => "u1_db{$n}", 'user' => "u1_db{$n}", 'vhost' => $vhost]],
            'pagination' => ['page' => $n, 'totalPages' => $total],
        ]]);
        $http = new FakeTransport([$page(1, 2, 'a.com'), $page(2, 2, null)]);
        $dbs = (new HostingerSource($http, 't', ''))->databases('u1', 'a.com', 7, false);

        self::assertSame(['a.com', null], array_column($dbs, 'domain'));
        self::assertStringNotContainsString('vhost=', $http->calls[0]['url']);
        self::assertStringContainsString('page=2&', $http->calls[1]['url']);
    }

    public function testDatabasePermissionsAlwaysSendEveryKnownPrivilege(): void
    {
        $http = new FakeTransport([['status' => 204]]);
        (new HostingerSource($http, 't', ''))->setDatabasePermissions('u1', 'a.com', 7, 'u1_loja', ['Select', 'Insert']);

        self::assertSame('PATCH', $http->calls[0]['method']);
        self::assertStringContainsString('/databases/u1_loja/change-permissions?', $http->calls[0]['url']);
        $sent = json_decode((string) $http->calls[0]['body'], true)['permissions'];
        self::assertCount(18, $sent);
        self::assertSame(['Insert', 'Select'], array_keys(array_filter($sent)));
    }

    public function testDatabaseActionsHitTheirPaths(): void
    {
        $http = new FakeTransport(array_fill(0, 6, ['status' => 204]));
        $s = new HostingerSource($http, 't', '');
        $s->deleteDatabase('u1', 'a.com', 7, 'u1_loja');
        $s->changeDatabasePassword('u1', 'a.com', 7, 'u1_loja', 'Senha123');
        $s->repairDatabase('u1', 'a.com', 7, 'u1_loja');
        $s->setDatabaseSite('u1', 'a.com', 7, 'u1_loja', 'b.com');
        $s->addRemoteConnection('u1', 'a.com', 7, 'u1_loja', '%');
        $s->deleteRemoteConnection('u1', 'a.com', 7, 'u1_loja', '203.0.113.10');

        $seen = array_map(static fn(array $c): string => $c['method'] . ' ' . strtok(substr($c['url'], strpos($c['url'], '/databases')), '?') . ' ' . $c['body'], $http->calls);
        self::assertSame([
            'DELETE /databases/u1_loja {}',
            'PATCH /databases/u1_loja/change-password {"password":"Senha123"}',
            'PATCH /databases/u1_loja/repair {}',
            'PATCH /databases/u1_loja/change-vhost {"vhost":"b.com"}',
            'POST /databases/u1_loja/remote-connections {"ip":"%"}',
            'DELETE /databases/u1_loja/remote-connections {"ip":"203.0.113.10"}',
        ], $seen);
    }

    public function testRemoteConnectionsAreNormalized(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            ['databaseName' => 'u1_loja', 'databaseUser' => 'u1_adm', 'ip' => '%'],
            ['databaseName' => 'u1_x'],
        ]])]);
        self::assertSame(
            [['db' => 'u1_loja', 'user' => 'u1_adm', 'ip' => '%']],
            (new HostingerSource($http, 't', ''))->remoteConnections('u1', 'a.com', 7),
        );
        self::assertStringContainsString('/databases/remote-connections?', $http->calls[0]['url']);
    }

    public function testWeakDatabasePasswordSurfacesTheRefusal(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"The password field must be at least 8 characters. (and 2 more errors)"}']]);
        $this->expectExceptionObject(ApiError::invalid('The password field must be at least 8 characters. (and 2 more errors)'));
        (new HostingerSource($http, 't', ''))->changeDatabasePassword('u1', 'a.com', 7, 'u1_loja', 'abc');
    }

    public function testDeleteAndOutputAddressTheJobByPwkey(): void
    {
        $http = new FakeTransport([['status' => 204], self::ok(['data' => ['output' => 'ERROR 500']])]);
        $source = new HostingerSource($http, 't', '');
        $source->deleteCronJob('u1', 'd.com', 7, 'EfMQFV8kc7');

        self::assertSame('DELETE', $http->calls[0]['method']);
        self::assertStringContainsString('/cron-jobs/EfMQFV8kc7?', $http->calls[0]['url']);
        self::assertSame('ERROR 500', $source->cronJobOutput('u1', 'd.com', 7, 'EfMQFV8kc7'));
        self::assertStringContainsString('/cron-jobs/EfMQFV8kc7/output?', $http->calls[1]['url']);
    }

    public function testPhpVersionMergesAndSortsVersions(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            'version' => '8.1', 'versionFull' => '8.1.27',
            'olderVersions' => ['7.4' => 'PHP 7.4', '8.0' => 'PHP 8.0'],
            'newerVersions' => ['8.3' => 'PHP 8.3', '8.2' => 'PHP 8.2'],
        ]])]);
        $info = (new HostingerSource($http, 't', ''))->phpVersion('u', 'd.com', 1);

        self::assertSame('8.1', $info['current']);
        self::assertSame(['7.4', '8.0', '8.1', '8.2', '8.3'], array_column($info['versions'], 'version'));
    }

    public function testSetPhpVersionAcceptsEmptySuccessBody(): void
    {
        $http = new FakeTransport([['status' => 200, 'body' => '']]);
        (new HostingerSource($http, 't', ''))->setPhpVersion('u', 'd.com', 1, '8.3');
        self::assertCount(1, $http->calls);
        self::assertSame(['phpVersion' => '8.3'], json_decode((string) $http->calls[0]['body'], true));
    }

    public function testSetPhpVersionWithoutResponseSucceedsWhenVersionWasApplied(): void
    {
        $http = new FakeTransport([['status' => 0], self::ok(['data' => ['version' => '8.3']])]);
        (new HostingerSource($http, 't', ''))->setPhpVersion('u', 'd.com', 1, '8.3');
        self::assertSame('GET', $http->calls[1]['method']);
    }

    public function testSetPhpVersionWithoutResponseFailsWhenVersionDidNotChange(): void
    {
        $http = new FakeTransport([['status' => 0], self::ok(['data' => ['version' => '8.1']])]);
        $this->expectExceptionObject(ApiError::upstream());
        (new HostingerSource($http, 't', ''))->setPhpVersion('u', 'd.com', 1, '8.3');
    }

    public function testSetPhpVersion401IsSessionExpiredWithoutRechecking(): void
    {
        $http = new FakeTransport([['status' => 401]]);
        try {
            (new HostingerSource($http, 't', ''))->setPhpVersion('u', 'd.com', 1, '8.3');
            self::fail('esperava session_expired');
        } catch (ApiError $e) {
            self::assertSame('session_expired', $e->errorCode);
        }
        self::assertCount(1, $http->calls);
    }

    public function testGitReposFlattensAutoDeployInfoAndTrimsInstallPath(): void
    {
        $http = new FakeTransport([self::ok(['data' => [
            [
                'id' => 702822,
                'repoUrl' => 'git@github.com:acme/site.git',
                'branch' => 'review',
                'installPath' => '/',
                'autoDeployInfo' => ['webhookUrl' => 'https://webhooks.hostinger.com/deploy/abc', 'webhookProvider' => 'Github', 'webhookSetupUrl' => 'https://github.com/acme/site/settings/hooks/new'],
            ],
            ['id' => 702823, 'repoUrl' => 'git@github.com:acme/app.git', 'branch' => 'main', 'installPath' => 'app'],
        ]])]);
        $repos = (new HostingerSource($http, 't', ''))->gitRepos('u123', 'loja.com', 42);

        self::assertStringEndsWith('/vhosts/loja.com/git-repos?gaid=', $http->calls[0]['url']);
        self::assertSame('', $repos[0]['installPath']);
        self::assertSame('https://webhooks.hostinger.com/deploy/abc', $repos[0]['webhookUrl']);
        self::assertSame('app', $repos[1]['installPath']);
        self::assertNull($repos[1]['webhookUrl']);
    }

    public function testDeployUsesPutOnRepoId(): void
    {
        $http = new FakeTransport([['status' => 204, 'body' => '']]);
        (new HostingerSource($http, 't', ''))->deployGitRepo('u123', 'loja.com', 42, 702822);

        self::assertSame('PUT', $http->calls[0]['method']);
        self::assertStringContainsString('/git-repos/702822/deploy', $http->calls[0]['url']);
    }

    public function testCreateGitRepoSurfacesTheRefusalFromHostinger(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"Install path directory is not empty"}']]);
        try {
            (new HostingerSource($http, 't', ''))->createGitRepo('u123', 'loja.com', 42, 'git@github.com:acme/site.git', 'main', 'app');
            self::fail('esperava ApiError');
        } catch (ApiError $e) {
            self::assertSame('invalid_input', $e->errorCode);
            self::assertSame('Install path directory is not empty', $e->getMessage());
        }
        self::assertSame('{"repository":"git@github.com:acme\/site.git","branch":"main","directory":"app"}', $http->calls[0]['body']);
    }

    public function testCreateGitRepoHidesLongOrMissingUpstreamMessages(): void
    {
        foreach ([['status' => 400, 'body' => '{"message":"' . str_repeat('x', 201) . '"}'], ['status' => 400, 'body' => '{"trace":"interno"}']] as $resp) {
            try {
                (new HostingerSource(new FakeTransport([$resp]), 't', ''))->createGitRepo('u', 'd.com', 1, 'git@h:a/b.git', 'main', '');
                self::fail('esperava ApiError');
            } catch (ApiError $e) {
                self::assertStringStartsWith('A Hostinger recusou', $e->getMessage());
            }
        }
    }

    public function testGitRepoOutputReadsTheDeploymentLog(): void
    {
        $http = new FakeTransport([self::ok(['data' => ['output' => "Deployment start
Deployment finished"]])]);
        $out = (new HostingerSource($http, 't', ''))->gitRepoOutput('u123', 'loja.com', 42, 702822);

        self::assertStringContainsString('Deployment finished', $out);
        self::assertStringContainsString('/git-repos/702822/output', $http->calls[0]['url']);
    }

    public function testCreateGitKeyWhenKeyAlreadyExistsReturnsCurrentKey(): void
    {
        $http = new FakeTransport([
            ['status' => 422, 'body' => '{"message":"Key pair already exists","errorCode":9999}'],
            self::ok(['data' => ['publicKey' => 'ssh-rsa AAA']]),
        ]);
        self::assertSame('ssh-rsa AAA', (new HostingerSource($http, 't', ''))->createGitKey('u', 'd.com', 1));
        self::assertSame('POST', $http->calls[0]['method']);
        self::assertSame('{}', $http->calls[0]['body']);
        self::assertSame('GET', $http->calls[1]['method']);
    }

    public function testDeleteAcceptsEmptyBody(): void
    {
        $http = new FakeTransport([['status' => 204, 'body' => '']]);
        (new HostingerSource($http, 't', ''))->deleteGitKey('u', 'd.com', 1);
        self::assertSame('DELETE', $http->calls[0]['method']);
    }

    public function testDnsZoneGroupsContentsUnquotesTextAndReadsNameservers(): void
    {
        $http = new FakeTransport([
            self::ok(['data' => [
                ['name' => '@', 'type' => 'TXT', 'ttl' => 14400, 'records' => [['content' => '"v=spf1 ~all"']]],
                ['name' => '@', 'type' => 'MX', 'ttl' => 14400, 'records' => [['content' => '5 mx1.hostinger.com'], ['content' => '10 mx2.hostinger.com']]],
                ['name' => 'quebrado', 'type' => 'A'],
                ['type' => 'A', 'ttl' => 60, 'records' => [['content' => '203.0.113.1']]],
            ]]),
            self::ok(['data' => ['nameservers' => ['ns1.dns-parking.com', 'ns2.dns-parking.com', 42]]]),
        ]);
        $zone = (new HostingerSource($http, 't', ''))->dnsZone('loja.com');

        self::assertSame([
            ['name' => '@', 'type' => 'TXT', 'ttl' => 14400, 'contents' => ['v=spf1 ~all']],
            ['name' => '@', 'type' => 'MX', 'ttl' => 14400, 'contents' => ['5 mx1.hostinger.com', '10 mx2.hostinger.com']],
        ], $zone['records']);
        self::assertSame(['ns1.dns-parking.com', 'ns2.dns-parking.com'], $zone['nameservers']);
        self::assertStringContainsString('domain=loja.com', $http->calls[0]['url']);
    }

    public function testSaveDnsRecordsSendsOneResourceRecordSet(): void
    {
        $http = new FakeTransport([self::ok(['data' => null])]);
        (new HostingerSource($http, 't', ''))->saveDnsRecords('loja.com', 'www', 'A', 3600, ['203.0.113.1', '203.0.113.2'], true);

        self::assertSame('PATCH', $http->calls[0]['method']);
        self::assertSame([
            'domain' => 'loja.com',
            'resource_records' => [[
                'name' => 'www',
                'type' => 'A',
                'ttl' => 3600,
                'records' => [
                    ['content' => '203.0.113.1', 'disabled' => false],
                    ['content' => '203.0.113.2', 'disabled' => false],
                ],
            ]],
            'overwrite' => true,
        ], json_decode($http->calls[0]['body'], true));
    }

    public function testSaveDnsRecordsSurfacesTheRefusalFromHostinger(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"Invalid record content"}']]);
        try {
            (new HostingerSource($http, 't', ''))->saveDnsRecords('loja.com', '@', 'A', 3600, ['nao-e-ip'], false);
            self::fail('esperava ApiError');
        } catch (ApiError $e) {
            self::assertSame('invalid_input', $e->errorCode);
            self::assertSame('Invalid record content', $e->getMessage());
        }
    }

    public function testDeleteDnsRecordsFiltersByNameAndType(): void
    {
        $http = new FakeTransport([['status' => 204, 'body' => '']]);
        (new HostingerSource($http, 't', ''))->deleteDnsRecords('loja.com', 'www', 'CNAME');

        self::assertSame('DELETE', $http->calls[0]['method']);
        self::assertSame(
            ['domain' => 'loja.com', 'filters' => [['name' => 'www', 'type' => 'CNAME']]],
            json_decode($http->calls[0]['body'], true),
        );
    }

    /** @return list<array> eventos emitidos por assistant() */
    private static function ask(FakeTransport $http, ?string $domain, ?array &$events = []): array
    {
        $events = [];
        (new HostingerSource($http, 'TOKEN', 'GA'))->assistant('Meu site caiu?', $domain, static function (array $e) use (&$events): void {
            $events[] = $e;
        });
        return $events;
    }

    public function testAssistantSendsQuestionWithSiteContextAndNormalizesTheStream(): void
    {
        $sse = "event: started\ndata: {}\n\n"
            . ": keep-alive\n\n"
            . "event: progress\ndata: {\"stage\":\"understanding_request\"}\n\n"
            . "event: progress\ndata: {\"stage\":\"outra\",\"label\":\"Consultando o site\"}\n\n"
            . "event: progress\ndata: {\"stage\":\"desconhecida\"}\n\n"
            . "event: visual\ndata: {\"visual\":{\"name\":\"toolCall\",\"payload\":{\"tool\":\"get_website\"}}}\n\n"
            . "event: text\ndata: {\"text\":\"Rascunho\",\"attempt_id\":\"a1\"}\n\n"
            . "event: text\r\ndata: {\"text\":\"Olá, \",\"attempt_id\":\"a2\"}\r\n\r\n"
            . "event: text\ndata: {\"text\":\"tudo certo.\",\"attempt_id\":\"a2\"}\n\n"
            . "event: completed\ndata: {\"message\":{\"content\":\"Olá, tudo certo.\"},\"handoff\":false}\n\n"
            . "event: text\ndata: {\"text\":\"depois do fim\"}\n\n";
        // Pedaços de 7 bytes: eventos, `\r\n` e caracteres UTF-8 partidos entre leituras.
        $http = new FakeTransport([['status' => 200, 'chunks' => str_split($sse, 7)]]);

        self::assertSame([
            ['type' => 'progress', 'label' => 'Entendendo a pergunta'],
            ['type' => 'progress', 'label' => 'Consultando o site'],
            ['type' => 'tool', 'name' => 'get_website'],
            ['type' => 'text', 'text' => 'Rascunho', 'reset' => true],
            ['type' => 'text', 'text' => 'Olá, ', 'reset' => true],
            ['type' => 'text', 'text' => 'tudo certo.', 'reset' => false],
            ['type' => 'done', 'text' => 'Olá, tudo certo.', 'handoff' => false],
        ], self::ask($http, 'loja.com'));

        $call = $http->calls[0];
        self::assertSame('POST', $call['method']);
        self::assertSame('https://hpanel.hostinger.com/api/message-hub/api/v2/jwt/conversation', $call['url']);
        self::assertSame('jwt=TOKEN; language=pt_BR', $call['cookie']);
        self::assertContains('accept: text/event-stream', $call['headers']);
        self::assertContains('x-widget-language: pt_BR', $call['headers']);
        $body = json_decode($call['body'], true);
        self::assertSame('Meu site caiu?', $body['message']);
        self::assertSame('https://hpanel.hostinger.com/websites/loja.com', $body['current_url']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $body['request_id']);
    }

    public function testAssistantWithoutSiteUsesPanelRootAndReportsHandoff(): void
    {
        $sse = "event: completed\ndata: {\"message\":{},\"handoff\":true}\n\n";
        $http = new FakeTransport([['status' => 200, 'body' => $sse]]);

        self::assertSame([['type' => 'done', 'text' => null, 'handoff' => true]], self::ask($http, null));
        self::assertSame('https://hpanel.hostinger.com/', json_decode($http->calls[0]['body'], true)['current_url']);
    }

    public function testAssistantUpstreamFailures(): void
    {
        $cases = [
            'session_expired' => ['status' => 401, 'body' => '{"message":"Unauthenticated"}'],
            'upstream_unavailable' => ['status' => 403, 'body' => '<html>cloudflare</html>'],
        ];
        foreach ($cases as $code => $resp) {
            $events = [];
            try {
                self::ask(new FakeTransport([$resp]), 'loja.com', $events);
                self::fail('esperava ApiError');
            } catch (ApiError $e) {
                self::assertSame($code, $e->errorCode);
                self::assertSame([], $events);
            }
        }
    }

    public function testAssistantStreamThatEndsWithoutCompletedIsUpstreamAfterPartialText(): void
    {
        $sse = "event: text\ndata: {\"text\":\"Começando\"}\n\nevent: error\ndata: {\"message\":\"detalhe interno\"}\n\n";
        $events = [];
        try {
            self::ask(new FakeTransport([['status' => 200, 'body' => $sse]]), null, $events);
            self::fail('esperava ApiError');
        } catch (ApiError $e) {
            self::assertSame('upstream_unavailable', $e->errorCode);
            self::assertStringNotContainsString('interno', $e->getMessage());
        }
        self::assertSame([['type' => 'text', 'text' => 'Começando', 'reset' => false]], $events);
    }

    public function testAccountAccessListsOnlyActiveAccessesWithServiceCount(): void
    {
        $http = new FakeTransport([
            self::ok(['data' => ['contact' => ['email' => 'eu@a.com'], 'access' => ['is_access_manager' => false, 'manager' => null]]]),
            self::ok(['data' => ['managing_me' => [], 'managed_by_me' => [
                ['id' => 11, 'email' => 'cliente@a.com', 'status' => 'active', 'allowed_orders' => ['m_1', 'Az2', 'Az3']],
                ['id' => 12, 'email' => 'pendente@a.com', 'status' => 'pending', 'allowed_orders' => ['m_9']],
                ['id' => '13', 'email' => 'malformado@a.com', 'status' => 'active'],
            ]]]),
        ]);
        $access = (new HostingerSource($http, 't', ''))->accountAccess();

        self::assertSame(['managing' => null, 'accesses' => [['id' => 11, 'email' => 'cliente@a.com', 'services' => 3]]], $access);
        self::assertStringContainsString('/api/auth/api/external/v1/profile', $http->calls[0]['url']);
        self::assertStringContainsString('/api/auth/api/external/v1/access?', $http->calls[1]['url']);
    }

    public function testAccountAccessWhileManagingReportsTheManagedEmailWithoutListing(): void
    {
        $http = new FakeTransport([
            self::ok(['data' => ['contact' => ['email' => 'cliente@a.com'], 'access' => ['is_access_manager' => true, 'manager' => ['id' => '99']]]]),
        ]);
        $access = (new HostingerSource($http, 't', ''))->accountAccess();

        self::assertSame(['managing' => 'cliente@a.com', 'accesses' => []], $access);
        self::assertCount(1, $http->calls);
    }

    public function testManageAndExitPostToTheAccessPathsAndReturnTheIssuedToken(): void
    {
        $managing = TestJwt::make(2000000000);
        $own = TestJwt::make(2000000001);
        $http = new FakeTransport([
            ['status' => 200, 'body' => '{"success":true,"data":null}', 'cookies' => ['jwt' => $managing, 'jwt_exp' => '2000086400']],
            ['status' => 200, 'body' => '{"success":true,"data":null}', 'cookies' => ['jwt' => $own]],
        ]);
        $s = new HostingerSource($http, 't', '');
        self::assertSame(['token' => $managing, 'exp' => 2000086400], $s->manageAccount(1892605));
        self::assertSame(['token' => $own, 'exp' => null], $s->exitManagedAccount());

        $seen = array_map(static fn(array $c): string => $c['method'] . ' ' . strtok(substr($c['url'], strlen(HostingerSource::BASE)), '?'), $http->calls);
        self::assertSame([
            'POST /api/auth/api/external/v1/access/1892605/impersonate',
            'POST /api/auth/api/external/v1/access/exit-impersonation',
        ], $seen);
    }

    public function testSwitchWithoutAUsableCookieReturnsNoToken(): void
    {
        $http = new FakeTransport([['status' => 204], ['status' => 200, 'body' => '{}', 'cookies' => ['jwt' => 'deleted']]]);
        $s = new HostingerSource($http, 't', '');
        self::assertNull($s->manageAccount(5));
        self::assertNull($s->exitManagedAccount());
    }

    public function testManageRefusalSurfacesTheMessageFromHostinger(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"message":"Access is not active"}']]);
        $this->expectExceptionObject(ApiError::invalid('Access is not active'));
        (new HostingerSource($http, 't', ''))->manageAccount(5);
    }
}
