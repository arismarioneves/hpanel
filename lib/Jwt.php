<?php

declare(strict_types=1);

namespace HPanel;

final class Jwt
{
    private const SHAPE = '/^eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D';

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::SHAPE, $token) === 1;
    }

    /** Timestamp `exp` do payload, sem validar assinatura (quem valida é a Hostinger). */
    public static function expiry(string $token): ?int
    {
        if (!self::isWellFormed($token)) {
            return null;
        }
        $payload = json_decode((string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
        return is_array($payload) && isset($payload['exp']) && is_numeric($payload['exp']) ? (int) $payload['exp'] : null;
    }

    /**
     * Validade (timestamp em segundos) do valor do cookie `jwt_exp` que a Hostinger grava junto com o `jwt`.
     * Aceita segundos, milissegundos ou uma data; null se o valor não for reconhecido.
     */
    public static function cookieExpiry(?string $raw): ?int
    {
        $v = trim(rawurldecode((string) $raw), " \t\"");
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{1,16}(\.\d+)?$/D', $v) === 1) {
            $n = (int) floor((float) $v);
            $n = $n >= 100_000_000_000 ? intdiv($n, 1000) : $n;
            return $n > 0 ? $n : null;
        }
        // Só datas absolutas (com ano): strtotime também entenderia expressões relativas como "tomorrow".
        $t = preg_match('/\d{4}/', $v) === 1 ? strtotime($v) : false;
        return $t === false || $t <= 0 ? null : $t;
    }
}
