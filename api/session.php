<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{Context, HostingerAuth, Http, Request};

Http::handle(['GET'], static function (Request $req, Context $ctx): array {
    $data = $ctx->session->data();
    if ($data === null) {
        return ['connected' => false, 'demo' => false];
    }
    if ($ctx->isDemo()) {
        return ['connected' => true, 'demo' => true, 'via' => null, 'expired' => false, 'renewSoon' => false, 'expiresAt' => null, 'minutesLeft' => null];
    }
    $exp = HostingerAuth::expiresAt($data);
    return [
        'connected' => true,
        'demo' => false,
        'via' => HostingerAuth::viaExtension($data) ? HostingerAuth::VIA_EXTENSION : 'token',
        'expired' => $exp !== null && $exp <= $ctx->now(),
        // A sessão (jwt_exp) pode seguir válida com o token perto de vencer: a página pede um novo à extensão.
        'renewSoon' => HostingerAuth::renewSoon($data, $ctx->now()),
    ] + HostingerAuth::validity($exp, $ctx->now());
}, false);
