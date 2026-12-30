<?php

declare(strict_types=1);

namespace HPanel;

/**
 * Servidores e sites da sessão (cache 1 h). Também é a checagem de posse:
 * username/domínio usados nas chamadas vêm daqui, nunca do cliente.
 */
final class Catalog
{
    private const TTL = 3600;
    private const ACCESS_TTL = 300;
    private const VPS_TTL = 60;

    /** @param \Closure(): DataSource $source */
    public function __construct(private Session $session, private \Closure $source)
    {
    }

    public function servers(bool $refresh = false): array
    {
        return $this->session->cached('servers', self::TTL, fn(): array => ($this->source)()->servers(), $refresh);
    }

    public function server(int $orderId): array
    {
        foreach ([false, true] as $refresh) {
            foreach ($this->servers($refresh)['value'] as $server) {
                if ((int) ($server['orderId'] ?? 0) === $orderId) {
                    return $server;
                }
            }
        }
        throw ApiError::notFound('Servidor não encontrado nesta conta.');
    }

    public function site(int $orderId, string $domain): array
    {
        foreach ($this->server($orderId)['websites'] ?? [] as $site) {
            if (strtolower((string) ($site['domain'] ?? '')) === $domain) {
                return self::ref($orderId, $site);
            }
        }
        throw ApiError::notFound('Site não encontrado neste servidor.');
    }

    public function mainSite(int $orderId): array
    {
        $sites = $this->server($orderId)['websites'] ?? [];
        foreach ($sites as $site) {
            if (($site['vhostType'] ?? '') === 'main') {
                return self::ref($orderId, $site);
            }
        }
        if ($sites !== []) {
            return self::ref($orderId, $sites[0]);
        }
        throw ApiError::notFound('Este servidor ainda não tem sites.');
    }

    public function resolve(int $orderId, mixed $domain): array
    {
        return $domain === null || $domain === '' ? $this->mainSite($orderId) : $this->site($orderId, Validate::domain($domain));
    }

    public function account(int $orderId, bool $refresh = false): array
    {
        $main = $this->mainSite($orderId);
        return $this->session->cached(
            "account:{$orderId}",
            self::TTL,
            fn(): array => ($this->source)()->account($main['username'], $main['domain'], $orderId),
            $refresh
        );
    }

    /**
     * Compartilhamento de conta (cache 5 min). Entrar ou sair de uma conta gerenciada (aqui ou no hPanel, que usa o
     * mesmo token) troca a conta por trás do token: o restante do cache da sessão era da conta anterior e é descartado.
     *
     * @return array{value: array{managing:?string, accesses:list<array{id:int, email:string, services:int}>}, cachedAt: int}
     */
    public function accountAccess(bool $refresh = false): array
    {
        $before = $this->session->data()['cache']['access']['value'] ?? null;
        $r = $this->session->cached('access', self::ACCESS_TTL, fn(): array => ($this->source)()->accountAccess(), $refresh);
        if (is_array($before) && ($before['managing'] ?? null) !== $r['value']['managing']) {
            $this->session->dropCache(['access']);
        }
        return $r;
    }

    /**
     * Só acessos da listagem atual da Hostinger. Devolve o JWT novo emitido na troca (ver DataSource).
     * @return array{token:string, exp:?int}|null
     */
    public function manageAccount(int $accessId): ?array
    {
        $ids = array_column($this->accountAccess(true)['value']['accesses'], 'id');
        if (!in_array($accessId, $ids, true)) {
            throw ApiError::notFound('Esse acesso não está disponível para esta conta.');
        }
        $token = ($this->source)()->manageAccount($accessId);
        $this->session->dropCache();
        return $token;
    }

    /**
     * Só com o gerenciamento de outra conta ativo. Devolve o JWT novo emitido na troca.
     * @return array{token:string, exp:?int}|null
     */
    public function exitManagedAccount(): ?array
    {
        if ($this->accountAccess(true)['value']['managing'] === null) {
            throw ApiError::invalid('Você não está gerenciando outra conta.');
        }
        $token = ($this->source)()->exitManagedAccount();
        $this->session->dropCache();
        return $token;
    }

    /** VPS da conta (cache curto: o estado muda por ações feitas aqui ou no hPanel). */
    public function vpsList(bool $refresh = false): array
    {
        return $this->session->cached('vps', self::VPS_TTL, fn(): array => ($this->source)()->vpsList(), $refresh);
    }

    public function vps(int $vpsId, bool $refresh = false): array
    {
        foreach ($refresh ? [true] : [false, true] as $fresh) {
            foreach ($this->vpsList($fresh)['value'] as $vps) {
                if ($vps['id'] === $vpsId) {
                    return $vps;
                }
            }
        }
        throw ApiError::notFound('VPS não encontrado nesta conta.');
    }

    /** Firewall da conta, com as regras, direto da Hostinger. */
    public function firewall(int $firewallId): array
    {
        foreach (($this->source)()->firewalls() as $firewall) {
            if ($firewall['id'] === $firewallId) {
                return $firewall;
            }
        }
        throw ApiError::notFound('Firewall não encontrado nesta conta.');
    }

    private static function ref(int $orderId, array $site): array
    {
        return ['orderId' => $orderId, 'domain' => (string) ($site['domain'] ?? ''), 'username' => (string) ($site['username'] ?? '')];
    }
}
