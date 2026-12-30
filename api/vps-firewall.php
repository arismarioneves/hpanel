<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, Http, Request, Validate};

/**
 * Firewalls da conta vistos a partir de um VPS. GET lista; POST `action`:
 * create | rename | delete | rule-save | rule-delete | activate | deactivate | sync.
 * A resposta é sempre a lista atualizada e o firewall ativo neste VPS.
 */
Http::handle(['GET', 'POST'], static function (Request $req, Context $ctx): array {
    $vpsId = $ctx->catalog->vps(Validate::id($req->get('id'), 'VPS'))['id'];
    $source = $ctx->source();
    $list = static fn(): array => [
        'firewalls' => $source->firewalls(),
        'activeId' => $ctx->catalog->vps($vpsId, true)['firewallId'],
    ];
    if ($req->method === 'GET') {
        return $list();
    }

    $action = $req->get('action');
    if ($action === 'create') {
        $source->createFirewall(Validate::firewallName($req->get('name')));
        return $list();
    }

    $firewall = $ctx->catalog->firewall(Validate::id($req->get('firewallId'), 'Firewall'));
    $fw = $firewall['id'];
    $rule = static function () use ($req, $firewall): int {
        $ruleId = Validate::id($req->get('ruleId'), 'Regra');
        return in_array($ruleId, array_column($firewall['rules'], 'id'), true)
            ? $ruleId
            : throw ApiError::notFound('Essa regra não está neste firewall.');
    };
    match ($action) {
        'rename' => $source->renameFirewall($fw, Validate::firewallName($req->get('name'))),
        'delete' => $source->deleteFirewall($fw),
        'rule-save' => $source->saveFirewallRule(
            $fw,
            $req->get('ruleId') === null || $req->get('ruleId') === '' ? null : $rule(),
            Validate::firewallRule($req->get('ruleAction'), $req->get('protocol'), $req->get('port'), $req->get('source'), $req->get('sourceDetail')),
        ),
        'rule-delete' => $source->deleteFirewallRule($fw, $rule()),
        'activate', 'deactivate', 'sync' => $source->vpsFirewallAction($vpsId, $fw, $action),
        default => throw ApiError::invalid('Ação inválida.'),
    };
    return $list();
});
