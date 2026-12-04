<?php

declare(strict_types=1);

namespace HPanel;

/**
 * Sessão deslizante do hPanel: /auth/refresh troca um JWT ainda válido por outro.
 *
 * A validade da sessão vem do cookie `jwt_exp` que a Hostinger grava junto com o `jwt` (guardada em `tokenExp`);
 * sem ele, vale o `exp` do próprio JWT. A sessão pode durar mais que cada token: a troca do token segue o que
 * vencer primeiro entre os dois (`renewBy`).
 */
final class HostingerAuth
{
    public const THRESHOLD = 900; // renova se faltar <= 15 min
    public const VIA_EXTENSION = 'extension';

    public function __construct(private HttpTransport $http)
    {
    }

    /**
     * Troca o JWT por um novo.
     *
     * @return array{token: string, exp: ?int}|null `exp` vem do cookie jwt_exp da resposta, se houver
     */
    public function renew(string $jwt): ?array
    {
        $r = $this->http->send(
            'POST',
            HostingerSource::BASE . '/api/auth/api/external/v1/auth/refresh',
            [
                'accept: application/json;charset=utf-8',
                'content-type: application/json',
                'referer: ' . HostingerSource::BASE . '/',
                'origin: ' . HostingerSource::BASE,
                'user-agent: ' . HostingerSource::UA,
            ],
            'jwt=' . $jwt . '; language=pt_BR',
            ''
        );
        if ($r['status'] < 200 || $r['status'] >= 300) {
            return null;
        }
        $new = $r['cookies']['jwt'] ?? null;
        if (!is_string($new) || !Jwt::isWellFormed($new)) {
            return null;
        }
        $exp = $r['cookies']['jwt_exp'] ?? null;
        return ['token' => $new, 'exp' => is_string($exp) ? Jwt::cookieExpiry($exp) : null];
    }

    /** Timestamp em que a sessão expira: o `jwt_exp` guardado ou, na falta dele, o `exp` do JWT. */
    public static function expiresAt(array $data): ?int
    {
        $exp = $data['tokenExp'] ?? null;
        return is_int($exp) ? $exp : Jwt::expiry((string) ($data['token'] ?? ''));
    }

    /** Timestamp até o qual o token precisa ser trocado: o menor entre o `exp` do JWT e o `jwt_exp`. */
    public static function renewBy(array $data): ?int
    {
        $known = array_filter(
            [Jwt::expiry((string) ($data['token'] ?? '')), self::expiresAt($data)],
            static fn(?int $t): bool => $t !== null
        );
        return $known === [] ? null : min($known);
    }

    /** O token está a até THRESHOLD segundos (ou além) do prazo de troca. */
    public static function renewSoon(array $data, int $now): bool
    {
        $by = self::renewBy($data);
        return $by !== null && $by - $now <= self::THRESHOLD;
    }

    /** @return array{expiresAt: ?int, minutesLeft: ?int} */
    public static function validity(?int $exp, int $now): array
    {
        return ['expiresAt' => $exp, 'minutesLeft' => $exp === null ? null : max(0, intdiv($exp - $now, 60))];
    }

    /** Grava o token e sua validade juntos: um `tokenExp` nunca sobrevive à troca do token. */
    public static function withToken(array $data, string $token, ?int $cookieExp): array
    {
        $data['token'] = $token;
        if ($cookieExp === null) {
            unset($data['tokenExp']);
        } else {
            $data['tokenExp'] = $cookieExp;
        }
        return $data;
    }

    /**
     * Sessão conectada pela extensão do navegador: quem renova é a própria extensão, no navegador, junto com o
     * login do usuário no hPanel. O refresh feito pelo servidor trocaria o token e derrubaria aquele login.
     */
    public static function viaExtension(?array $data): bool
    {
        return ($data['via'] ?? null) === self::VIA_EXTENSION;
    }

    /** Token (e validade do jwt_exp) entregue pela extensão: substitui o atual e deixa a renovação com ela. */
    public function adopt(Session $session, string $token, ?int $cookieExp = null): void
    {
        $session->withLock(function () use ($session, $token, $cookieExp): void {
            $data = $session->reload() ?? throw ApiError::notConnected();
            $sameToken = ($data['token'] ?? null) === $token;
            if ($sameToken && self::viaExtension($data) && ($data['tokenExp'] ?? null) === $cookieExp) {
                return;
            }
            $data = self::withToken($data, $token, $cookieExp);
            $data['via'] = self::VIA_EXTENSION;
            if (!$sameToken) {
                // O login no navegador pode ser de outra conta: o cache da sessão é refeito com o token novo.
                unset($data['cache']);
            }
            $session->write($data);
        });
    }

    /** JWT (e validade do jwt_exp) emitido pela própria Hostinger numa troca de conta: substitui o atual, que deixou de valer. */
    public function replace(Session $session, string $token, ?int $cookieExp): void
    {
        $session->withLock(function () use ($session, $token, $cookieExp): void {
            $data = $session->reload() ?? throw ApiError::notConnected();
            $session->write(self::withToken($data, $token, $cookieExp));
        });
    }

    /** Devolve um token utilizável, renovando-o (com lock) quando preciso. */
    public function ensureFresh(Session $session, int $now, bool $force = false): string
    {
        $data = $session->data() ?? throw ApiError::notConnected();
        $token = (string) ($data['token'] ?? '');
        if (self::viaExtension($data)) {
            if ($force) {
                throw ApiError::renewedByExtension();
            }
            if ((self::expiresAt($data) ?? PHP_INT_MAX) > $now) {
                return $token;
            }
            throw ApiError::sessionExpired();
        }
        if (!$force && (self::renewBy($data) ?? 0) - $now > self::THRESHOLD) {
            return $token;
        }

        return $session->withLock(function () use ($session, $now, $force): string {
            $data = $session->reload() ?? throw ApiError::notConnected();
            $token = (string) ($data['token'] ?? '');
            $exp = self::renewBy($data) ?? 0;
            if (!$force && $exp - $now > self::THRESHOLD) {
                return $token; // outra requisição já renovou
            }
            $new = $this->renew($token);
            if ($new !== null) {
                $session->write(self::withToken($data, $new['token'], $new['exp']));
                return $new['token'];
            }
            if ($exp <= $now) {
                throw ApiError::sessionExpired();
            }
            if ($force) {
                throw ApiError::upstream();
            }
            return $token;
        });
    }
}
