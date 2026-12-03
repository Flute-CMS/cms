<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Resilience;

use Flute\Core\Resilience\ProxyUrl;
use PHPUnit\Framework\TestCase;

final class ProxyUrlTest extends TestCase
{
    public function test_known_schemes_with_a_host_are_valid(): void
    {
        foreach ([
            'http://1.2.3.4:3128',
            'https://proxy.example.com',
            'socks5://user:pass@1.2.3.4:1080',
            'socks5h://user@proxy.example.com:1080/',
        ] as $url) {
            self::assertTrue(ProxyUrl::valid($url), $url);
        }

        foreach ([
            '',
            '1.2.3.4:1080',
            'ftp://1.2.3.4',
            'socks5://',
            'http://h/path',
            'http://h?x=1',
            'javascript:x',
        ] as $url) {
            self::assertFalse(ProxyUrl::valid($url), $url);
        }
    }

    public function test_the_password_is_never_shown_back(): void
    {
        self::assertSame('socks5://user@1.2.3.4:1080', ProxyUrl::withoutPassword('socks5://user:s3cret@1.2.3.4:1080'));
        self::assertSame('http://1.2.3.4:3128', ProxyUrl::withoutPassword('http://1.2.3.4:3128'));
    }

    public function test_a_resubmitted_address_without_password_keeps_the_stored_one(): void
    {
        $stored = 'socks5://user:s3cret@1.2.3.4:1080';

        self::assertSame($stored, ProxyUrl::keepPassword('socks5://user@1.2.3.4:1080', $stored));
        self::assertSame('socks5h://user:s3cret@1.2.3.4', ProxyUrl::keepPassword('socks5h://user@1.2.3.4', $stored));
        self::assertSame('socks5://user:new@1.2.3.4:1080', ProxyUrl::keepPassword(
            'socks5://user:new@1.2.3.4:1080',
            $stored,
        ));
        self::assertSame('socks5://1.2.3.4:1080', ProxyUrl::keepPassword('socks5://1.2.3.4:1080', $stored));
        self::assertSame('socks5://other@1.2.3.4:1080', ProxyUrl::keepPassword('socks5://other@1.2.3.4:1080', $stored));
        self::assertSame('socks5://user@5.6.7.8:1080', ProxyUrl::keepPassword('socks5://user@5.6.7.8:1080', $stored));
        self::assertSame('', ProxyUrl::keepPassword('', $stored));
    }

    public function test_client_options(): void
    {
        self::assertSame([], ProxyUrl::guzzle(''));
        self::assertSame(['proxy' => 'socks5h://1.2.3.4:1080'], ProxyUrl::guzzle(' socks5h://1.2.3.4:1080 '));
        self::assertSame([CURLOPT_PROXY => 'http://1.2.3.4:3128'], ProxyUrl::curl('http://1.2.3.4:3128'));
        self::assertSame(
            [CURLOPT_PROXYUSERPWD => 'user:pass', CURLOPT_PROXY => 'socks5://1.2.3.4:1080'],
            ProxyUrl::curl('socks5://user:pass@1.2.3.4:1080'),
        );
    }
}
