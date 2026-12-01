<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Connect\PlatformConnect;
use Flute\Tests\Support\FluteTestCase;

final class PlatformConnectTest extends FluteTestCase
{
    public function test_the_challenge_is_s256_of_the_verifier(): void
    {
        self::assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            PlatformConnect::challenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
        );
    }

    public function test_plain_http_is_allowed_for_loopback_only(): void
    {
        self::assertTrue(PlatformClient::isSecureUrl('https://api.flute-cms.com'));
        self::assertTrue(PlatformClient::isSecureUrl('http://127.0.0.1:18080'));
        self::assertTrue(PlatformClient::isSecureUrl('http://localhost:18080'));
        self::assertTrue(PlatformClient::isSecureUrl('http://[::1]:18080'));
        self::assertFalse(PlatformClient::isSecureUrl('http://api.flute-cms.com'));
        self::assertFalse(PlatformClient::isSecureUrl('http://127.0.0.1.evil.com'));
        self::assertFalse(PlatformClient::isSecureUrl('ftp://127.0.0.1'));
    }
}
