<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{Context, Http, Request, Validate};

/**
 * Novo site (vazio) num servidor. POST `orderId` + `domain` inicia a criação; GET com os mesmos parâmetros
 * acompanha: `state` pending | ready | failed. Ao ficar pronto, o catálogo de servidores da sessão é renovado
 * para o site aparecer no painel.
 */
Http::handle(['GET', 'POST'], static function (Request $req, Context $ctx): array {
    $orderId = Validate::orderId($req->get('orderId'));
    $ctx->catalog->server($orderId);
    $domain = Validate::domain($req->get('domain'));
    $source = $ctx->source();

    if ($req->method === 'POST') {
        $source->createWebsite($orderId, $domain);
        return ['state' => 'pending'];
    }

    if ($source->websiteSetupStatus($orderId, $domain) === 'failed') {
        return ['state' => 'failed'];
    }
    foreach ($source->hostedDomains() as $d) {
        if ($d['domain'] === $domain && $d['orderId'] === $orderId) {
            $ctx->catalog->servers(true);
            return ['state' => 'ready'];
        }
    }
    return ['state' => 'pending'];
});
