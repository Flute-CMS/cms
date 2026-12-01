<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Services\PanelHttp;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

/** IP literals and `localhost`, so no DNS server or network is touched. */
final class PanelImportSsrfTest extends FluteTestCase
{
    private function assertHost(string $host): void
    {
        PanelHttp::assertHostAllowed($host);
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function blockedProvider(): array
    {
        return [
            'cloud metadata' => ['169.254.169.254'],
            'link-local' => ['169.254.10.1'],
            'unspecified' => ['0.0.0.0'],
            'ipv6 link-local' => ['[fe80::1]'],
            'ipv4-mapped metadata' => ['[::ffff:169.254.169.254]'],
        ];
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function allowedProvider(): array
    {
        return [
            'public' => ['8.8.8.8'],
            'loopback (same-box panel)' => ['127.0.0.1'],
            'rfc1918 lan panel' => ['192.168.1.20'],
            'cgnat / tailscale panel' => ['100.101.102.103'],
            'ipv6 loopback literal' => ['[::1]'],
            'ipv6 ula panel' => ['[fd00::20]'],
            'public ipv6' => ['[2606:4700:4700::1111]'],
        ];
    }

    #[DataProvider('blockedProvider')]
    public function test_metadata_and_reserved_hosts_are_blocked(string $host): void
    {
        // The guard throws a __()-translated error; assert any Throwable, since i18n is not booted here.
        $this->expectException(\Throwable::class);
        $this->assertHost($host);
    }

    #[DataProvider('allowedProvider')]
    public function test_public_and_lan_hosts_are_allowed_by_default(string $host): void
    {
        $this->assertHost($host);
        $this->addToAssertionCount(1);
    }

    public function test_the_panel_client_refuses_a_redirect_to_the_metadata_address(): void
    {
        $handler = new MockHandler([
            new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            new Response(200, [], 'secret'),
        ]);

        try {
            PanelHttp::client(['handler' => $handler])->get('http://127.0.0.1/api');
            self::fail('the redirect hop must be refused');
        } catch (Throwable) {
            self::assertCount(1, $handler, 'the metadata address is never asked');
        }
    }

    public function test_a_named_host_is_pinned_to_the_checked_address(): void
    {
        $handler = new MockHandler([new Response(200)]);

        PanelHttp::client(['handler' => $handler])->get('http://localhost:8080/api');

        $options = (array) $handler->getLastOptions();
        self::assertMatchesRegularExpression(
            '/^localhost:8080:(127\.0\.0\.1|\[::1\])(,|$)/',
            (string) ( $options['curl'][CURLOPT_RESOLVE][0] ?? '' ),
        );
    }

    public function test_the_panel_client_never_falls_back_to_the_stream_transport(): void
    {
        $config = ( new \ReflectionProperty(\GuzzleHttp\Client::class, 'config') )->getValue(PanelHttp::client());
        $stack = is_array($config) ? $config['handler'] ?? null : null;
        self::assertInstanceOf(\GuzzleHttp\HandlerStack::class, $stack);

        self::assertInstanceOf(
            \Flute\Core\Resilience\CurlTransport::class,
            ( new \ReflectionProperty(\GuzzleHttp\HandlerStack::class, 'handler') )->getValue($stack),
        );
    }

    public function test_an_ipv6_panel_literal_is_reached(): void
    {
        $handler = new MockHandler([new Response(200)]);

        self::assertSame(200, PanelHttp::client(['handler' => $handler])->get('http://[::1]:8080/')->getStatusCode());
    }

    public function test_the_panel_client_refuses_the_metadata_address_before_sending(): void
    {
        $handler = new MockHandler([new Response(200)]);

        try {
            PanelHttp::client(['handler' => $handler])->get('http://169.254.169.254/');
            self::fail('the metadata address must be refused');
        } catch (Throwable) {
            self::assertCount(1, $handler);
        }
    }
}
