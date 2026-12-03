<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\ServerEnvironment;
use PHPUnit\Framework\TestCase;

final class ServerEnvironmentTest extends TestCase
{
    public function test_nginx_with_php_fpm_over_http2(): void
    {
        $env = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'nginx/1.27.1', 'SERVER_PROTOCOL' => 'HTTP/2.0', 'HTTPS' => 'on'],
            'fpm-fcgi',
            false,
        );

        self::assertSame(ServerEnvironment::NGINX, $env->server);
        self::assertSame('2', $env->protocol);
        self::assertTrue($env->secure);
        self::assertFalse($env->proxied);
        self::assertNull($env->cdn);
        self::assertTrue($env->reachesBrowserOverHttp2());
    }

    public function test_apache_over_http1_is_not_http2(): void
    {
        $env = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'Apache/2.4.62 (Unix)', 'SERVER_PROTOCOL' => 'HTTP/1.1'],
            'fpm-fcgi',
            false,
        );

        self::assertSame(ServerEnvironment::APACHE, $env->server);
        self::assertSame('1.1', $env->protocol);
        self::assertFalse($env->reachesBrowserOverHttp2());
    }

    public function test_the_sapi_names_frankenphp_the_builtin_server_and_mod_php(): void
    {
        self::assertSame(
            ServerEnvironment::FRANKENPHP,
            ServerEnvironment::detect(['SERVER_SOFTWARE' => 'Caddy'], 'frankenphp', true)->server,
        );
        self::assertTrue(ServerEnvironment::detect([], 'frankenphp', true)->worker);
        self::assertSame(
            ServerEnvironment::BUILTIN,
            ServerEnvironment::detect(['SERVER_SOFTWARE' => 'PHP 8.4 Development Server'], 'cli-server', false)->server,
        );
        self::assertSame(ServerEnvironment::APACHE, ServerEnvironment::detect([], 'apache2handler', false)->server);
        self::assertSame(
            ServerEnvironment::LITESPEED,
            ServerEnvironment::detect(['SERVER_SOFTWARE' => 'LiteSpeed'], 'litespeed', false)->server,
        );
        self::assertSame(ServerEnvironment::UNKNOWN, ServerEnvironment::detect([], 'fpm-fcgi', false)->server);
    }

    public function test_cloudflare_in_front_reaches_the_browser_over_http2_whatever_php_sees(): void
    {
        $env = ServerEnvironment::detect(
            [
                'SERVER_SOFTWARE' => 'nginx',
                'SERVER_PROTOCOL' => 'HTTP/1.1',
                'HTTP_CF_RAY' => '8c1-AMS',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ],
            'fpm-fcgi',
            false,
        );

        self::assertSame('cloudflare', $env->cdn);
        self::assertTrue($env->proxied);
        self::assertTrue($env->secure);
        self::assertTrue($env->reachesBrowserOverHttp2());
    }

    public function test_a_plain_reverse_proxy_is_seen_by_its_headers(): void
    {
        $env = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'nginx', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'],
            'fpm-fcgi',
            false,
        );

        self::assertTrue($env->proxied);
        self::assertNull($env->cdn);
        self::assertSame(
            '3',
            ServerEnvironment::detect(['SERVER_PROTOCOL' => 'HTTP/3'], 'frankenphp', false)->protocol,
        );
    }
}
