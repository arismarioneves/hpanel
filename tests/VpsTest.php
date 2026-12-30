<?php

declare(strict_types=1);

namespace HPanel\Tests;

use HPanel\ApiError;
use HPanel\DemoSource;
use HPanel\HostingerSource;
use HPanel\Tests\Support\FakeTransport;
use HPanel\Validate;
use PHPUnit\Framework\TestCase;

final class VpsTest extends TestCase
{
    private static function ok(array $json): array
    {
        return ['status' => 200, 'body' => json_encode($json)];
    }

    public function testListNormalizesServerData(): void
    {
        $http = new FakeTransport([self::ok(['data' => [[
            'id' => 10, 'hostname' => 'srv.example', 'state' => 'running', 'actions_lock' => 'unlocked',
            'bandwidth_used' => '5,030', 'disk_usage' => 5295, 'firewall_group_id' => null,
            'ipv4' => [['address' => '203.0.113.5', 'ptr' => 'srv.example']],
            'ipv6' => [['address' => '2001:db8::5']],
            'metadata' => ['plan_title' => 'KVM 1'], 'template' => ['label' => 'Ubuntu'],
        ], ['sem' => 'id']]])]);
        $list = (new HostingerSource($http, 't', ''))->vpsList();

        self::assertCount(1, $list);
        self::assertSame(5030.0, $list[0]['bandwidthUsedMb']);
        self::assertSame('203.0.113.5', $list[0]['ip']);
        self::assertSame(['IPv4', 'IPv6'], array_column($list[0]['ips'], 'type'));
        self::assertSame('KVM 1', $list[0]['plan']);
        self::assertFalse($list[0]['locked']);
    }

    public function testOverviewSurvivesMissingPartsAndReadsMissingScanner(): void
    {
        $http = new FakeTransport([
            ['status' => 500],
            self::ok(['data' => ['points' => [['timestamp' => 100, 'cpu_usage' => ['avg' => 2.5], 'memory' => ['used_avg' => 10, 'total' => 40], 'bandwidth' => ['in' => 3, 'out' => 4], 'uptime' => 60]]]]),
            self::ok(['data' => [['state' => 'enabled', 'frequence' => 7]]]),
            ['status' => 422, 'body' => '{"error":{"code":2042,"message":"Monarx is not installed."}}'],
        ]);
        $o = (new HostingerSource($http, 't', ''))->vpsOverview(10);

        self::assertNull($o['stats']);
        self::assertSame([[100, 2.5, 10.0, 3.0, 4.0]], $o['metrics']['points']);
        self::assertSame(60, $o['metrics']['uptime']);
        self::assertSame(7, $o['backupDays']);
        self::assertFalse($o['malware']);
    }

    public function testOverviewDoesNotHideExpiredSession(): void
    {
        $this->expectExceptionObject(ApiError::sessionExpired());
        (new HostingerSource(new FakeTransport([['status' => 401]]), 't', ''))->vpsOverview(10);
    }

    public function testFirewallRuleIsSentInSnakeCaseWithIdempotencyKey(): void
    {
        $http = new FakeTransport([['status' => 200, 'body' => '{}']]);
        (new HostingerSource($http, 't', ''))->saveFirewallRule(7, 3, Validate::firewallRule('accept', 'SSH', 'ignorada', 'custom', '198.51.100.0/24'));
        $call = $http->calls[0];

        self::assertSame('PATCH', $call['method']);
        self::assertStringContainsString('/api/vps/v1/firewall/7/rules/3', $call['url']);
        self::assertSame(['action' => 'accept', 'protocol' => 'SSH', 'port' => '22', 'source' => 'custom', 'source_detail' => '198.51.100.0/24'], json_decode($call['body'], true));
        self::assertNotEmpty(preg_grep('/^idempotency-key: [0-9a-f]{64}$/', $call['headers']));
    }

    public function testRefusalShowsHostingerMessage(): void
    {
        $http = new FakeTransport([['status' => 422, 'body' => '{"error":{"code":2004,"message":"Hostname already in use."}}']]);
        $this->expectExceptionObject(ApiError::invalid('Hostname already in use.'));
        (new HostingerSource($http, 't', ''))->setVpsHostname(1, 'a.example.com');
    }

    public function testConsoleLinkComesFromUrlFieldAndMustBeHttps(): void
    {
        $http = new FakeTransport([self::ok(['data' => ['url' => 'https://console.example/1?session_id=x']]), self::ok(['data' => ['url' => 'javascript:alert(1)']])]);
        $source = new HostingerSource($http, 't', '');
        self::assertSame('https://console.example/1?session_id=x', $source->vpsConsoleLink(1));

        $this->expectExceptionObject(ApiError::upstream());
        $source->vpsConsoleLink(1);
    }

    public function testPowerActionPostsToTheChosenServer(): void
    {
        foreach (['start', 'stop', 'restart'] as $action) {
            $http = new FakeTransport([['status' => 200, 'body' => '{}']]);
            (new HostingerSource($http, 't', ''))->vpsPower(42, $action);

            self::assertSame('POST', $http->calls[0]['method']);
            self::assertStringContainsString("/api/vps/v1/virtual-machine/42/{$action}", $http->calls[0]['url']);
        }
    }

    public function testRootPasswordRules(): void
    {
        self::assertSame('Abcdefgh123;', Validate::rootPassword('Abcdefgh123;'));
        foreach (['Abc123;', 'abcdefgh123;', 'Abcdefgh1234', 'Abcdefgh 123;', 'Abcdefgh123;"', null] as $bad) {
            try {
                Validate::rootPassword($bad);
                self::fail('esperava recusa: ' . var_export($bad, true));
            } catch (ApiError $e) {
                self::assertSame('invalid_input', $e->errorCode);
            }
        }
    }

    public function testFirewallRuleRefusesBadPortAndSource(): void
    {
        self::assertSame('any', Validate::firewallRule('drop', 'ICMP', '', 'any', 'x')['port']);
        foreach ([['TCP', '0', 'any', ''], ['TCP', '90:80', 'any', ''], ['TCP', '70000', 'any', ''], ['FTP', '21', 'any', ''], ['TCP', '80', 'custom', '10.0.0.1/33'], ['TCP', '80', 'custom', 'casa']] as [$protocol, $port, $source, $detail]) {
            try {
                Validate::firewallRule('accept', $protocol, $port, $source, $detail);
                self::fail("esperava recusa: {$protocol} {$port} {$detail}");
            } catch (ApiError $e) {
                self::assertSame('invalid_input', $e->errorCode);
            }
        }
    }

    public function testSshKeyMustBeSingleLinePublicKey(): void
    {
        self::assertSame('ssh-ed25519 AAAAC3Nz a@b', Validate::sshPublicKey(" ssh-ed25519 AAAAC3Nz a@b\n"));
        $this->expectException(ApiError::class);
        Validate::sshPublicKey("-----BEGIN OPENSSH PRIVATE KEY-----\nabc");
    }

    public function testDemoReadsButNeverChanges(): void
    {
        $demo = new DemoSource();
        $id = $demo->vpsList()[0]['id'];
        self::assertNotEmpty($demo->vpsOverview($id)['metrics']['points']);

        $this->expectExceptionObject(DemoSource::blocked());
        $demo->setVpsRootPassword($id, 'Abcdefgh123;');
    }
}
