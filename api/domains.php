<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, Http, Request, Validate};

/**
 * Domínios da conta. GET: os registrados na Hostinger e os que têm site em algum servidor (`serverTitle` vem
 * dos servidores desta conta; null = servidor de outra conta com acesso compartilhado).
 * POST `action` verify + `domain`: se o domínio pode receber um site (`txt` = registro TXT exigido) e em
 * qual servidor desta conta ele já está (`hostedOn`).
 */
Http::handle(['GET', 'POST'], static function (Request $req, Context $ctx): array {
    $titles = [];
    foreach ($ctx->catalog->servers($req->flag('refresh'))['value'] as $server) {
        $titles[(int) ($server['orderId'] ?? 0)] = (string) ($server['title'] ?? '');
    }
    $source = $ctx->source();
    $hosted = array_map(
        static fn(array $d): array => $d + ['serverTitle' => $titles[$d['orderId']] ?? null],
        $source->hostedDomains(),
    );

    if ($req->method === 'GET') {
        return ['registered' => $source->registeredDomains(), 'hosted' => $hosted];
    }
    if ($req->get('action') !== 'verify') {
        throw ApiError::invalid('Ação inválida.');
    }

    $domain = Validate::domain($req->get('domain'));
    $hostedOn = null;
    foreach ($hosted as $d) {
        if ($d['domain'] === $domain) {
            $hostedOn = ['orderId' => $d['orderId'], 'serverTitle' => $d['serverTitle']];
            break;
        }
    }
    return $source->verifyDomain($domain) + ['hostedOn' => $hostedOn];
});
