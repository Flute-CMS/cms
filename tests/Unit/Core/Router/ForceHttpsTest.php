<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\ForceHttps;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ForceHttpsTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    }

    public function test_a_plain_http_request_goes_to_the_same_address_over_https(): void
    {
        self::assertSame('https://site.test/shop/item?id=4', ForceHttps::target(
            Request::create('http://site.test/shop/item?id=4'),
            'https://site.test',
            true,
        ));
    }

    public function test_the_configured_port_is_kept_and_a_plain_http_port_is_not(): void
    {
        self::assertSame('https://site.test:8443/', ForceHttps::target(
            Request::create('http://site.test:8080/'),
            'https://site.test:8443',
            true,
        ));
        self::assertSame('https://mirror.test/', ForceHttps::target(
            Request::create('http://mirror.test:8080/'),
            'https://site.test',
            true,
        ));
    }

    public function test_nothing_moves_while_off_or_without_an_https_site_address(): void
    {
        $request = Request::create('http://site.test/');

        self::assertNull(ForceHttps::target($request, 'https://site.test', false));
        self::assertNull(ForceHttps::target($request, 'http://site.test', true));
    }

    public function test_a_secure_request_and_one_from_a_trusted_proxy_stay(): void
    {
        self::assertNull(ForceHttps::target(Request::create('https://site.test/'), 'https://site.test', true));

        Request::setTrustedProxies(['10.0.0.1'], Request::HEADER_X_FORWARDED_PROTO);
        $proxied = Request::create('http://site.test/', server: [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        self::assertNull(ForceHttps::target($proxied, 'https://site.test', true));

        $spoofed = Request::create('http://site.test/', server: [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        self::assertSame('https://site.test/', ForceHttps::target($spoofed, 'https://site.test', true));
    }

    public function test_health_probes_and_the_installer_are_never_moved(): void
    {
        foreach (['/health', '/health/live', '/install', '/install/step'] as $path) {
            self::assertNull(
                ForceHttps::target(Request::create('http://site.test' . $path), 'https://site.test', true),
                $path,
            );
        }

        self::assertNotNull(ForceHttps::target(Request::create('http://site.test/healthy'), 'https://site.test', true));
    }
}
