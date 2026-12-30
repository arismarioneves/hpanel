<?php

declare(strict_types=1);

namespace HPanel;

final class Validate
{
    private const TOKEN_EXPIRY_MAX = 10 * 365 * 86400; // validade mais distante aceita para o jwt_exp
    private const DOMAIN ='/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])$/D';

    public static function orderId(mixed $v): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
            return (int) $v;
        }
        throw ApiError::invalid('Servidor inválido.');
    }

    public static function domain(mixed $v): string
    {
        $d = is_string($v) ? strtolower(trim($v)) : '';
        if (preg_match(self::DOMAIN, $d) === 1) {
            return $d;
        }
        throw ApiError::invalid('Domínio inválido.');
    }

    public static function dbName(mixed $v): string
    {
        if (is_string($v) && preg_match('/^[A-Za-z0-9_]{1,64}$/D', $v) === 1) {
            return $v;
        }
        throw ApiError::invalid('Banco de dados inválido.');
    }

    /** Banco da própria conta: o nome precisa começar com o prefixo `<username>_`. */
    public static function accountDb(mixed $v, string $username): string
    {
        $db = self::dbName($v);
        if ($username !== '' && str_starts_with($db, $username . '_')) {
            return $db;
        }
        throw ApiError::invalid('Banco de dados inválido.');
    }

    /** Privilégios MySQL que o hPanel controla por usuário de banco. */
    public const DB_PRIVILEGES = [
        'Alter', 'Alter routine', 'Create', 'Create routine', 'Create temporary tables', 'Create view',
        'Delete', 'Drop', 'Event', 'Execute', 'Index', 'Insert', 'Lock tables', 'References',
        'Select', 'Show view', 'Trigger', 'Update',
    ];

    /**
     * Privilégios concedidos (os ausentes são revogados). Nome fora da lista é recusado:
     * a Hostinger aceita chave desconhecida e revoga tudo.
     * @return list<string>
     */
    public static function dbPermissions(mixed $v): array
    {
        if (!is_array($v) || !array_is_list($v)) {
            throw ApiError::invalid('Permissões inválidas.');
        }
        foreach ($v as $p) {
            if (!is_string($p) || !in_array($p, self::DB_PRIVILEGES, true)) {
                throw ApiError::invalid('Permissões inválidas.');
            }
        }
        return array_values(array_intersect(self::DB_PRIVILEGES, $v));
    }

    /** IPv4/IPv6 de quem acessa o MySQL de fora, ou `%` para qualquer host. */
    public static function remoteIp(mixed $v): string
    {
        $ip = is_string($v) ? trim($v) : '';
        if ($ip === '%' || filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
        throw ApiError::invalid('IP inválido. Informe um IPv4 ou IPv6, como 203.0.113.10, ou marque "Qualquer host".');
    }

    /**
     * Parte do nome (banco ou usuário MySQL) digitada após o prefixo `<username>_` da conta.
     * Mesmas regras do formulário do hPanel: até 14 caracteres, letras, números e `_`, sem começar com `_`.
     */
    public static function dbSuffix(mixed $v, string $what): string
    {
        if (is_string($v) && preg_match('/^(?!_)[A-Za-z0-9_]{1,14}$/D', $v) === 1) {
            return $v;
        }
        throw ApiError::invalid("{$what} inválido. Use até 14 letras, números ou _ (sem começar com _).");
    }

    /** Senha do usuário MySQL: 8+ caracteres com minúscula, maiúscula e número (exigência do hPanel). */
    public static function dbPassword(#[\SensitiveParameter] mixed $v): string
    {
        $p = is_string($v) ? $v : '';
        $ok = strlen($p) >= 8 && strlen($p) <= 128
            && preg_match('/[a-z]/', $p) === 1 && preg_match('/[A-Z]/', $p) === 1 && preg_match('/\d/', $p) === 1
            && preg_match('/[\x00-\x1F\x7F]/', $p) === 0;
        if ($ok) {
            return $p;
        }
        throw ApiError::invalid('Senha inválida. Use de 8 a 128 caracteres, com letra minúscula, maiúscula e número.');
    }

    public static function repoId(mixed $v): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
            return (int) $v;
        }
        throw ApiError::invalid('Repositório inválido.');
    }

    /** `https://host/user/repo.git` ou `git@host:user/repo.git` (o hPanel aceita os dois). */
    public static function accessId(mixed $v): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
            return (int) $v;
        }
        throw ApiError::invalid('Acesso inválido.');
    }

    public static function repoUrl(mixed $v): string
    {
        $u = is_string($v) ? trim($v) : '';
        $ok = $u !== '' && strlen($u) <= 512
            && preg_match('#^(https://[A-Za-z0-9.-]+(?::\d+)?/\S+|(?:ssh://)?[A-Za-z0-9._-]+@[A-Za-z0-9.-]+[:/]\S+)$#D', $u) === 1;
        if ($ok) {
            return $u;
        }
        throw ApiError::invalid('URL do repositório inválida. Use https://github.com/usuario/repo.git ou git@github.com:usuario/repo.git.');
    }

    public static function branch(mixed $v): string
    {
        $b = is_string($v) ? trim($v) : '';
        if (preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,254}$#D', $b) === 1 && !str_contains($b, '..')) {
            return $b;
        }
        throw ApiError::invalid('Branch inválida.');
    }

    /** Pasta de destino relativa ao domínio; vazia = `public_html`. */
    public static function directory(mixed $v): string
    {
        $d = trim(is_string($v) ? trim($v) : '', '/');
        if ($d === '') {
            return '';
        }
        if (preg_match('#^[A-Za-z0-9._/-]{1,255}$#D', $d) === 1 && !str_contains($d, '..')) {
            return $d;
        }
        throw ApiError::invalid('Diretório inválido. Use um caminho relativo simples, como "app" ou "site/publico".');
    }

    public static function phpVersion(mixed $v): string
    {
        if (is_string($v) && preg_match('/^\d{1,2}\.\d{1,2}$/D', $v) === 1) {
            return $v;
        }
        throw ApiError::invalid('Versão PHP inválida.');
    }

    /** Expressão de 5 campos (minuto hora dia mês dia-da-semana) com números, `*`, `,`, `-` e `/`. */
    public static function cronTime(mixed $v): string
    {
        $t = is_string($v) ? trim(preg_replace('/\s+/', ' ', $v) ?? '') : '';
        if (strlen($t) <= 100 && preg_match('#^[0-9*,/-]+( [0-9*,/-]+){4}$#D', $t) === 1) {
            return $t;
        }
        throw ApiError::invalid('Horário inválido. Use 5 campos, como "0 0 * * *" (minuto hora dia mês dia-da-semana).');
    }

    /** Comando de uma linha só (a Hostinger grava no crontab da conta). */
    public static function cronCommand(mixed $v): string
    {
        $c = is_string($v) ? trim($v) : '';
        if ($c !== '' && strlen($c) <= 1000 && preg_match('/[\x00-\x1F\x7F]/', $c) === 0) {
            return $c;
        }
        throw ApiError::invalid('Comando inválido. Informe um comando de uma linha só (até 1000 caracteres).');
    }

    public static function cronId(mixed $v): string
    {
        if (is_string($v) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $v) === 1) {
            return $v;
        }
        throw ApiError::invalid('Tarefa cron inválida.');
    }

    /** Tipos que a Hostinger aceita no editor de zona. */
    public const DNS_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];

    public static function dnsType(mixed $v): string
    {
        $t = is_string($v) ? strtoupper(trim($v)) : '';
        if (in_array($t, self::DNS_TYPES, true)) {
            return $t;
        }
        throw ApiError::invalid('Tipo de registro inválido.');
    }

    /** `@` para o domínio raiz ou um subdomínio relativo (curingas e rótulos com `_` são aceitos). */
    public static function dnsName(mixed $v): string
    {
        $n = is_string($v) ? trim($v) : null;
        if ($n === '') {
            $n = '@';
        }
        if ($n === null) {
            throw ApiError::invalid('Nome inválido. Use "@" para o domínio ou um subdomínio, como "www".');
        }
        if (strlen($n) <= 253 && preg_match('/^(?:@|[A-Za-z0-9_*-]{1,63}(?:\.[A-Za-z0-9_-]{1,63})*)$/D', $n) === 1) {
            return $n;
        }
        throw ApiError::invalid('Nome inválido. Use "@" para o domínio ou um subdomínio, como "www".');
    }

    public static function dnsTtl(mixed $v): int
    {
        $ttl = is_int($v) || (is_string($v) && preg_match('/^\d{1,7}$/D', $v) === 1) ? (int) $v : -1;
        if ($ttl >= 60 && $ttl <= 86400) {
            return $ttl;
        }
        throw ApiError::invalid('TTL inválido. Informe um valor entre 60 e 86400 segundos.');
    }

    /**
     * Conteúdos do conjunto `name`+`type`: um por linha na interface, sem linha vazia.
     * @return list<string>
     */
    public static function dnsContents(mixed $v): array
    {
        $items = [];
        foreach (is_array($v) ? $v : [$v] as $item) {
            $c = is_string($item) ? trim($item) : '';
            if ($c === '' || strlen($c) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $c) === 1) {
                throw ApiError::invalid('Conteúdo inválido. Informe um valor por linha, de até 2048 caracteres.');
            }
            $items[] = $c;
        }
        if ($items === [] || count($items) > 50) {
            throw ApiError::invalid('Informe de 1 a 50 conteúdos para o registro.');
        }
        return $items;
    }

    public const ASSISTANT_MAX = 2000;

    /** Pergunta ao assistente de IA: texto livre de até ASSISTANT_MAX caracteres; quebras de linha valem. */
    public static function assistantMessage(mixed $v): string
    {
        $m = is_string($v) ? trim(str_replace(["\r\n", "\r"], "\n", $v)) : '';
        $ok = $m !== '' && mb_check_encoding($m, 'UTF-8') && mb_strlen($m) <= self::ASSISTANT_MAX
            && preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $m) === 0;
        if ($ok) {
            return $m;
        }
        throw ApiError::invalid('Escreva uma pergunta de até ' . self::ASSISTANT_MAX . ' caracteres.');
    }

    /** Validade (timestamp em segundos) do cookie `jwt_exp` enviada pela extensão; null quando ela não informa. */
    public static function tokenExpiry(mixed $v, int $now): ?int
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v) && $v > 0 && $v <= $now + self::TOKEN_EXPIRY_MAX) {
            return $v;
        }
        throw ApiError::invalid('Validade do token inválida.');
    }

    /** Identificadores numéricos de VPS, firewall e regra. */
    public static function id(mixed $v, string $what): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && preg_match('/^[1-9]\d{0,17}$/D', $v) === 1) {
            return (int) $v;
        }
        throw ApiError::invalid("{$what} inválido.");
    }

    /** Símbolos que o hPanel aceita (e exige ao menos um) na senha root. */
    private const ROOT_SYMBOLS = "-().&@?'#,/;+";

    public static function rootPassword(#[\SensitiveParameter] mixed $v): string
    {
        $p = is_string($v) ? $v : '';
        $symbols = preg_quote(self::ROOT_SYMBOLS, '/');
        $ok = preg_match("/^[A-Za-z0-9{$symbols}]{12,50}$/D", $p) === 1
            && preg_match('/[a-z]/', $p) === 1 && preg_match('/[A-Z]/', $p) === 1 && preg_match('/\d/', $p) === 1
            && strpbrk($p, self::ROOT_SYMBOLS) !== false;
        if ($ok) {
            return $p;
        }
        throw ApiError::invalid('Senha inválida. Use de 12 a 50 caracteres, sem espaços, com maiúscula, minúscula, número e um destes símbolos: ' . self::ROOT_SYMBOLS);
    }

    public static function hostname(mixed $v): string
    {
        $h = is_string($v) ? strtolower(trim($v)) : '';
        if (preg_match(self::DOMAIN, $h) === 1) {
            return $h;
        }
        throw ApiError::invalid('Nome de host inválido. Use um nome completo, como servidor.exemplo.com.');
    }

    /** @return array{ns1:string, ns2?:string} */
    public static function resolvers(mixed $ns1, mixed $ns2): array
    {
        $ip = static function (mixed $v): string {
            $s = is_string($v) ? trim($v) : '';
            if (filter_var($s, FILTER_VALIDATE_IP) === false) {
                throw ApiError::invalid('Resolvedor DNS inválido. Informe um endereço IP.');
            }
            return $s;
        };
        $out = ['ns1' => $ip($ns1)];
        if ($ns2 !== null && $ns2 !== '') {
            $out['ns2'] = $ip($ns2);
        }
        return $out;
    }

    public static function sshPublicKey(mixed $v): string
    {
        $k = is_string($v) ? trim($v) : '';
        $types = 'ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(?:256|384|521)|sk-ssh-ed25519@openssh\.com|sk-ecdsa-sha2-nistp256@openssh\.com';
        if (strlen($k) <= 8192 && preg_match("#^(?:{$types}) [A-Za-z0-9+/]+={0,3}(?: [^\\x00-\\x1F\\x7F]*)?$#D", $k) === 1) {
            return $k;
        }
        throw ApiError::invalid('Chave SSH inválida. Cole a chave pública em uma linha só, começando com ssh-ed25519 ou ssh-rsa.');
    }

    public static function firewallName(mixed $v): string
    {
        $n = is_string($v) ? trim($v) : '';
        if ($n !== '' && mb_check_encoding($n, 'UTF-8') && mb_strlen($n) <= 64 && preg_match('/[\x00-\x1F\x7F]/', $n) === 0) {
            return $n;
        }
        throw ApiError::invalid('Nome inválido. Use até 64 caracteres.');
    }

    /** Protocolo → porta: null = escolhida pelo usuário; o resto é fixo. */
    private const FIREWALL_PORTS = [
        'TCP' => null, 'UDP' => null,
        'ICMP' => 'any', 'ICMPv6' => 'any', 'GRE' => 'any', 'ESP' => 'any', 'AH' => 'any',
        'SSH' => '22', 'HTTP' => '80', 'HTTPS' => '443', 'MySQL' => '3306', 'PostgreSQL' => '5432',
    ];

    /** @return array{action:string, protocol:string, port:string, source:string, sourceDetail:string} */
    public static function firewallRule(mixed $action, mixed $protocol, mixed $port, mixed $source, mixed $sourceDetail): array
    {
        if ($action !== 'accept' && $action !== 'drop') {
            throw ApiError::invalid('Ação da regra inválida.');
        }
        if (!is_string($protocol) || !array_key_exists($protocol, self::FIREWALL_PORTS)) {
            throw ApiError::invalid('Protocolo inválido.');
        }
        $fixed = self::FIREWALL_PORTS[$protocol];
        if ($fixed === null) {
            $fixed = is_string($port) || is_int($port) ? trim((string) $port) : '';
            $valid = preg_match('/^(\d{1,5})(?::(\d{1,5}))?$/D', $fixed, $m) === 1
                && (int) $m[1] >= 1 && (int) $m[1] <= 65535
                && (!isset($m[2]) || ((int) $m[2] > (int) $m[1] && (int) $m[2] <= 65535));
            if (!$valid) {
                throw ApiError::invalid('Porta inválida. Use um número de 1 a 65535 ou um intervalo, como 8000:8100.');
            }
        }
        if ($source === 'any') {
            $detail = 'any';
        } else {
            $detail = is_string($sourceDetail) ? trim($sourceDetail) : '';
            [$ip, $bits] = array_pad(explode('/', $detail, 2), 2, null);
            $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 32 : (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 128 : 0);
            if ($source !== 'custom' || $max === 0 || ($bits !== null && (!ctype_digit($bits) || (int) $bits > $max))) {
                throw ApiError::invalid('Origem inválida. Informe um IP ou uma faixa, como 203.0.113.0/24.');
            }
        }
        return ['action' => $action, 'protocol' => $protocol, 'port' => $fixed, 'source' => $source, 'sourceDetail' => $detail];
    }

    public static function jwt(mixed $v): string
    {
        $t = is_string($v) ? trim($v) : '';
        if (strlen($t) <= 8192 && Jwt::isWellFormed($t)) {
            return $t;
        }
        throw ApiError::invalid('Isso não parece um token JWT. Ele começa com "eyJ" e tem três partes separadas por ponto.');
    }
}
