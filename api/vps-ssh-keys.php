<?php

declare(strict_types=1);

require __DIR__ . '/../lib/autoload.php';

use HPanel\{ApiError, Context, Http, Request, Validate};

/** Chaves SSH do VPS. GET lista; POST `action` add|delete devolve a lista atualizada. */
Http::handle(['GET', 'POST'], static function (Request $req, Context $ctx): array {
    $id = $ctx->catalog->vps(Validate::id($req->get('id'), 'VPS'))['id'];
    $source = $ctx->source();
    if ($req->method === 'POST') {
        match ($req->get('action')) {
            'add' => $source->addVpsSshKey($id, Validate::sshPublicKey($req->get('key'))),
            // Só uma chave que está neste VPS, com o texto exatamente como a Hostinger o guarda.
            'delete' => $source->deleteVpsSshKey($id, in_array($req->get('key'), array_column($source->vpsSshKeys($id), 'key'), true)
                ? $req->get('key')
                : throw ApiError::notFound('Essa chave não está neste VPS.')),
            default => throw ApiError::invalid('Ação inválida.'),
        };
    }
    return ['keys' => $source->vpsSshKeys($id)];
});
