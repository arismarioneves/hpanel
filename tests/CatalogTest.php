<?php

declare(strict_types=1);

namespace HPanel\Tests;

use HPanel\ApiError;
use HPanel\Catalog;
use HPanel\DataSource;
use HPanel\Session;
use HPanel\SessionStore;
use PHPUnit\Framework\TestCase;
use HPanel\Tests\Support\TempDir;

final class CatalogTest extends TestCase
{
    private string $dir;
    private int $fetches = 0;
    private array $access = ['managing' => null, 'accesses' => [['id' => 7, 'email' => 'cliente@a.com', 'services' => 3]]];
    /** @var list<string> */
    private array $switches = [];

    protected function setUp(): void
    {
        $this->dir = TempDir::make('hpanel-cat');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    private function catalog(): Catalog
    {
        $store = new SessionStore($this->dir, random_bytes(32));
        $session = new Session($store, null, '/', false, static function (): void {}, static fn() => 1000);
        $session->start(['token' => 't']);
        $source = $this->createMock(DataSource::class);
        $source->method('servers')->willReturnCallback(function (): array {
            $this->fetches++;
            return [[
                'orderId' => 10,
                'websites' => [
                    ['domain' => 'blog.loja.com', 'vhostType' => 'subdomain', 'username' => 'u10'],
                    ['domain' => 'loja.com', 'vhostType' => 'main', 'username' => 'u10'],
                ],
            ]];
        });
        $source->method('accountAccess')->willReturnCallback(fn(): array => $this->access);
        $source->method('manageAccount')->willReturnCallback(function (int $id): void {
            $this->switches[] = "manage {$id}";
        });
        $source->method('exitManagedAccount')->willReturnCallback(function (): void {
            $this->switches[] = 'exit';
        });
        return new Catalog($session, static fn() => $source);
    }

    public function testSiteResolvesUsernameFromOwnedServer(): void
    {
        self::assertSame(['orderId' => 10, 'domain' => 'blog.loja.com', 'username' => 'u10'], $this->catalog()->site(10, 'blog.loja.com'));
    }

    public function testDomainFromAnotherServerIsNotFound(): void
    {
        $this->expectExceptionObject(ApiError::notFound('Site não encontrado neste servidor.'));
        $this->catalog()->site(10, 'alheio.com');
    }

    public function testUnknownServerRetriesOnceWithFreshDataThenFails(): void
    {
        $c = $this->catalog();
        try {
            $c->server(99);
            self::fail('esperava not_found');
        } catch (ApiError $e) {
            self::assertSame('not_found', $e->errorCode);
        }
        self::assertSame(2, $this->fetches, '1 do cache inicial + 1 refresh');
    }

    public function testResolveDefaultsToMainSite(): void
    {
        $c = $this->catalog();
        self::assertSame('loja.com', $c->resolve(10, null)['domain']);
        self::assertSame('blog.loja.com', $c->resolve(10, 'BLOG.loja.com')['domain']);
    }

    public function testManageOnlyAcceptsAnAccessFromTheCurrentListing(): void
    {
        $c = $this->catalog();
        try {
            $c->manageAccount(8);
            self::fail('esperava not_found');
        } catch (ApiError $e) {
            self::assertSame('not_found', $e->errorCode);
        }
        $c->manageAccount(7);
        self::assertSame(['manage 7'], $this->switches);
    }

    public function testSwitchingAccountDropsTheCacheOfThePreviousAccount(): void
    {
        $c = $this->catalog();
        $c->servers();
        $c->manageAccount(7);
        $c->servers();
        self::assertSame(2, $this->fetches, 'servidores da conta anterior não são reaproveitados');
    }

    public function testExitRequiresAnActiveManagedAccount(): void
    {
        $c = $this->catalog();
        try {
            $c->exitManagedAccount();
            self::fail('esperava invalid_input');
        } catch (ApiError $e) {
            self::assertSame('invalid_input', $e->errorCode);
        }
        $this->access = ['managing' => 'cliente@a.com', 'accesses' => []];
        $c->exitManagedAccount();
        self::assertSame(['exit'], $this->switches);
    }

    public function testManagedAccountChangedElsewhereDropsTheCache(): void
    {
        $c = $this->catalog();
        $c->servers();
        $c->accountAccess();
        $this->access = ['managing' => 'cliente@a.com', 'accesses' => []];
        self::assertSame('cliente@a.com', $c->accountAccess(true)['value']['managing']);
        $c->servers();
        self::assertSame(2, $this->fetches);
        self::assertSame('cliente@a.com', $c->accountAccess()['value']['managing'], 'o próprio estado continua em cache');
    }
}
