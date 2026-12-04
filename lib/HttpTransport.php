<?php

declare(strict_types=1);

namespace HPanel;

interface HttpTransport
{
    /**
     * @param list<string> $headers
     * @return array{status:int, body:?string, cookies:array<string,string>} status 0 = falha de rede
     */
    public function send(string $method, string $url, array $headers, string $cookie, ?string $body): array;

    /**
     * Resposta lida aos pedaços: `onChunk` recebe o corpo conforme chega, só em status 2xx
     * (outros status descartam o corpo).
     * @param list<string> $headers
     * @param callable(string): void $onChunk
     * @return int status HTTP; 0 = falha de rede (também no meio da leitura)
     */
    public function stream(string $method, string $url, array $headers, string $cookie, string $body, callable $onChunk): int;
}
