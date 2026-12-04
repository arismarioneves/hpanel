<?php

declare(strict_types=1);

namespace HPanel\Tests;

use HPanel\Jwt;
use HPanel\Tests\Support\TestJwt;
use PHPUnit\Framework\TestCase;

final class JwtTest extends TestCase
{
    public function testReadsExpFromUnpaddedBase64Url(): void
    {
        self::assertSame(1893456000, Jwt::expiry(TestJwt::make(1893456000)));
    }

    public function testRejectsMalformedTokens(): void
    {
        self::assertFalse(Jwt::isWellFormed('abc'));
        self::assertFalse(Jwt::isWellFormed('eyJ.a'));
        self::assertFalse(Jwt::isWellFormed('eyJa.b.c d'));
        self::assertNull(Jwt::expiry('eyJa.bm9wZQ.c'));
    }

    public function testRejectsTrailingNewline(): void
    {
        self::assertFalse(Jwt::isWellFormed(TestJwt::make(1) . "\n"));
    }

    public function testCookieExpiryAcceptsSecondsMillisecondsAndDates(): void
    {
        self::assertSame(1893456000, Jwt::cookieExpiry('1893456000'));
        self::assertSame(1893456000, Jwt::cookieExpiry('1893456000123'));
        self::assertSame(1893456000, Jwt::cookieExpiry('1893456000.75'));
        self::assertSame(1893456000, Jwt::cookieExpiry('%221893456000%22'));
        self::assertSame(1893456000, Jwt::cookieExpiry('2030-01-01T00:00:00Z'));
        self::assertSame(1893456000, Jwt::cookieExpiry('Tue, 01 Jan 2030 00:00:00 GMT'));
    }

    public function testCookieExpiryIgnoresUnknownValues(): void
    {
        foreach ([null, '', '0', 'deleted', 'tomorrow', '+1 hour', '-5'] as $raw) {
            self::assertNull(Jwt::cookieExpiry($raw), var_export($raw, true));
        }
    }

    public function testPayloadWithoutExpHasNoExpiry(): void
    {
        $t = 'eyJ0eXAiOiJKV1QifQ.' . rtrim(strtr(base64_encode('{"sub":"x"}'), '+/', '-_'), '=') . '.c2ln';
        self::assertTrue(Jwt::isWellFormed($t));
        self::assertNull(Jwt::expiry($t));
    }
}
