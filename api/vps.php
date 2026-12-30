<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, Http, Request, Validate};

/**
 * Sem `id`: lista os VPS da conta. Com `id`: o VPS e os indicadores da visão geral.
 * `refresh=1` ignora o cache.
 */
Http::handle(['GET'], static function (Request $req, Context $ctx): array {
    $refresh = $req->get('refresh') === '1';
    $source = $ctx->source();
    $locations = static function () use ($source): array {
        try {
            return $source->vpsDataCenters();
        } catch (ApiError $e) {
            if ($e->errorCode === 'session_expired') {
                throw $e;
            }
            return []; // só o nome da cidade falta
        }
    };

    $id = $req->get('id');
    if ($id === null || $id === '') {
        return ['vps' => $ctx->catalog->vpsList($refresh)['value']];
    }
    $vps = $ctx->catalog->vps(Validate::id($id, 'VPS'), $refresh);
    return [
        'vps' => $vps,
        'cachedAt' => $ctx->catalog->vpsList()['cachedAt'],
        'location' => $locations()[$vps['dataCenterId']] ?? null,
        'overview' => $source->vpsOverview($vps['id']),
    ];
});
