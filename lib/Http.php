<?php

declare(strict_types=1);

namespace HPanel;

final class Http
{
    public const CSP = "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; "
        . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";

    public static function securityHeaders(): void
    {
        header('Content-Security-Policy: ' . self::CSP);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    }

    /** Mutação só com header próprio e origem do mesmo host (inclui porta). */
    public static function checkCsrf(array $server): void
    {
        $denied = ApiError::forbidden('Requisição recusada por segurança. Recarregue a página e tente de novo.');
        if (($server['HTTP_X_HPANEL'] ?? '') !== '1') {
            throw $denied;
        }
        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        $origin = (string) ($server['HTTP_ORIGIN'] ?? $server['HTTP_REFERER'] ?? '');
        $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $port = parse_url($origin, PHP_URL_PORT);
        if ($port !== null && $port !== false) {
            $originHost .= ':' . $port;
        }
        if ($host === '' || $originHost !== $host) {
            throw $denied;
        }
    }

    /** @return array{0:int, 1:array} status HTTP e envelope */
    public static function run(callable $fn): array
    {
        try {
            return [200, ['ok' => true, 'data' => $fn()]];
        } catch (ApiError $e) {
            return [$e->status, ['ok' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()]];
        } catch (ConfigException $e) {
            error_log('HPanel config: ' . $e->getMessage());
            return [500, ['ok' => false, 'code' => 'internal', 'message' => $e->getMessage()]];
        } catch (\Throwable $e) {
            error_log('HPanel: ' . $e);
            return [500, ['ok' => false, 'code' => 'internal', 'message' => 'Algo deu errado do nosso lado. Tente novamente.']];
        }
    }

    /**
     * @param list<string> $methods
     * @param callable(Request, Context): mixed $handler
     */
    public static function handle(array $methods, callable $handler, bool $refreshToken = true): never
    {
        self::securityHeaders();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        [$status, $payload] = self::run(static function () use ($methods, $handler, $refreshToken): mixed {
            return $handler(...self::prepare($methods, $refreshToken));
        });

        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Resposta em NDJSON (um evento JSON por linha), enviada à medida que o handler chama `emit`.
     * Erro antes do primeiro evento sai no envelope de sempre, com o status HTTP do erro;
     * depois dele, como último evento: `{type:"error", code, message}`.
     *
     * @param list<string> $methods
     * @param callable(Request, Context, \Closure(array): void): void $handler
     */
    public static function stream(array $methods, callable $handler): never
    {
        self::securityHeaders();
        header('Cache-Control: no-store');
        // A resposta dura o quanto o upstream levar; o próprio transporte tem teto de tempo.
        set_time_limit(0);
        ini_set('zlib.output_compression', '0');

        $started = false;
        $emit = static function (array $event) use (&$started): void {
            if (!$started) {
                $started = true;
                header('Content-Type: application/x-ndjson; charset=utf-8');
                header('X-Accel-Buffering: no');
                while (ob_get_level() > 0) {
                    ob_end_flush();
                }
            }
            echo json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
            flush();
        };

        [$status, $payload] = self::run(static function () use ($methods, $handler, $emit): mixed {
            [$request, $ctx] = self::prepare($methods, true);
            $handler($request, $ctx, $emit);
            return null;
        });

        if ($started) {
            if (!$payload['ok']) {
                $emit(['type' => 'error', 'code' => $payload['code'], 'message' => $payload['message']]);
            }
        } else {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code($status);
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    /**
     * Método permitido, CSRF nas mutações e renovação oportunista do token.
     * @param list<string> $methods
     * @return array{0: Request, 1: Context}
     */
    private static function prepare(array $methods, bool $refreshToken): array
    {
        $request = Request::fromGlobals();
        if (!in_array($request->method, $methods, true)) {
            throw ApiError::methodNotAllowed();
        }
        if ($request->method !== 'GET') {
            self::checkCsrf($_SERVER);
        }
        $ctx = App::context();
        if ($refreshToken && $ctx->session->isConnected() && !$ctx->isDemo()) {
            try {
                // Renovação oportunista: toda chamada autenticada mantém o token vivo.
                $ctx->freshToken();
            } catch (ApiError) {
                // O handler relança o erro se de fato precisar da Hostinger.
            }
        }
        return [$request, $ctx];
    }
}
