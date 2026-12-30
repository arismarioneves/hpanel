<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, Http, Request, Validate};

/** Ações e configurações do VPS. POST `action`: start | stop | restart | root-password | hostname | nameservers | reset-firewall | reset-ssh | clean-logs. */
Http::handle(['POST'], static function (Request $req, Context $ctx): array {
    $id = $ctx->catalog->vps(Validate::id($req->get('id'), 'VPS'))['id'];
    $source = $ctx->source();
    $action = $req->get('action');
    match ($action) {
        'start', 'stop', 'restart' => $source->vpsPower($id, $action),
        'root-password' => $source->setVpsRootPassword($id, Validate::rootPassword($req->get('password'))),
        'hostname' => $source->setVpsHostname($id, Validate::hostname($req->get('hostname'))),
        'nameservers' => $source->setVpsNameservers($id, Validate::resolvers($req->get('ns1'), $req->get('ns2'))),
        'reset-firewall' => $source->resetVpsFirewallConfig($id),
        'reset-ssh' => $source->resetVpsSsh($id),
        'clean-logs' => $source->cleanVpsLogs($id),
        default => throw ApiError::invalid('Ação inválida.'),
    };
    return ['id' => $id];
});
