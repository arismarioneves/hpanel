<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{Context, Http, Request, Validate};

/** Link temporário do console web do VPS. */
Http::handle(['GET'], static function (Request $req, Context $ctx): array {
    $id = $ctx->catalog->vps(Validate::id($req->get('id'), 'VPS'))['id'];
    return ['link' => $ctx->source()->vpsConsoleLink($id)];
});
