<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{Context, DemoSource, HostingerAuth, Http, Request};

Http::handle(['POST'], static function (Request $req, Context $ctx): array {
    if ($ctx->isDemo()) {
        throw DemoSource::blocked();
    }
    $ctx->auth()->ensureFresh($ctx->session, $ctx->now(), true);
    return HostingerAuth::validity(HostingerAuth::expiresAt($ctx->session->data() ?? []), $ctx->now());
}, false);
