<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{Context, Http, Request, Validate};

/**
 * Assistente de IA da Hostinger (Kodee). POST `message` e, opcionalmente, `orderId` (+ `domain`;
 * sem ele, o site principal) para a pergunta ir com o contexto daquele site.
 * Responde em NDJSON, um evento por linha (formato em DataSource::assistant).
 */
Http::stream(['POST'], static function (Request $req, Context $ctx, \Closure $emit): void {
    $message = Validate::assistantMessage($req->get('message'));
    $orderId = $req->get('orderId');
    $domain = $orderId === null ? null : $ctx->catalog->resolve(Validate::orderId($orderId), $req->get('domain'))['domain'];
    $ctx->source()->assistant($message, $domain, $emit);
});
