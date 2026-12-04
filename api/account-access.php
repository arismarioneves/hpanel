<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, HostingerAuth, Http, Request, Validate};

/**
 * Compartilhamento de conta (lado de quem gerencia). GET: conta gerenciada agora e acessos disponíveis.
 * POST `action`: manage (`id` de um acesso da listagem) | exit.
 *
 * A troca de conta faz a Hostinger emitir um JWT novo e invalidar o anterior. Conectado pela extensão, o token é o
 * mesmo do login no navegador: a troca acontece lá (a extensão a faz e repassa o token novo); feita aqui, o cookie
 * do navegador ficaria com o token invalidado e o login no hPanel cairia.
 */
Http::handle(['GET', 'POST'], static function (Request $req, Context $ctx): array {
    if ($req->method === 'GET') {
        $r = $ctx->catalog->accountAccess($req->flag('refresh'));
        return $r['value'] + ['cachedAt' => $r['cachedAt']];
    }

    if (!$ctx->isDemo() && HostingerAuth::viaExtension($ctx->session->data())) {
        throw ApiError::switchedByExtension();
    }
    $issued = match ($req->get('action')) {
        'manage' => $ctx->catalog->manageAccount(Validate::accessId($req->get('id'))),
        'exit' => $ctx->catalog->exitManagedAccount(),
        default => throw ApiError::invalid('Ação inválida.'),
    };
    if ($issued !== null) {
        $ctx->auth()->replace($ctx->session, $issued['token'], $issued['exp']);
    }
    return [];
});
