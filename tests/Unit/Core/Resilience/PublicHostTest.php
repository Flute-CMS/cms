<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Resilience;

use Flute\Core\Resilience\PublicHost;
use Flute\Tests\Support\FluteTestCase;

final class PublicHostTest extends FluteTestCase
{
    public function test_non_public_addresses_are_rejected_in_every_spelling(): void
    {
        foreach ([
            '127.0.0.1',
            '127.1',
            '0x7f.1',
            '0.0.0.0',
            '10.0.0.1',
            '192.168.1.1',
            '169.254.169.254',
            '100.64.0.1',
            '::1',
            '::',
            '[::1]',
            'fe80::1',
            'fc00::1',
            '::ffff:127.0.0.1',
            '[::ffff:169.254.169.254]',
            '::ffff:10.0.0.1',
            '64:ff9b::7f00:1',
            'localhost',
            'foo.localhost',
            '',
        ] as $host) {
            self::assertNull(PublicHost::resolve($host), $host);
        }
    }

    public function test_public_literals_pass(): void
    {
        self::assertSame(['8.8.8.8'], PublicHost::resolve('8.8.8.8'));
        self::assertSame(['2606:4700::1111'], PublicHost::resolve('[2606:4700::1111]'));
        self::assertTrue(PublicHost::isPublicIp('::ffff:8.8.8.8'));
    }

    public function test_special_purpose_ranges_and_wrapped_forms_are_rejected(): void
    {
        foreach ([
            '192.0.0.1',
            '192.0.2.1',
            '192.88.99.1',
            '198.18.0.1',
            '198.19.255.255',
            '198.51.100.7',
            '203.0.113.7',
            '224.0.0.1',
            '239.255.255.250',
            '240.0.0.1',
            '255.255.255.255',
            '172.31.0.1',
            '2002:7f00:1::1',
            '2002:a9fe:a9fe::',
            '64:ff9b:1::7f00:1',
            '::ffff:0:7f00:1',
            '100::1',
            '2001::1',
            '2001:db8::1',
            '3fff::1',
            '5f00::1',
            'fec0::1',
            'ff02::1',
        ] as $ip) {
            self::assertFalse(PublicHost::isPublicIp($ip), $ip);
        }

        foreach (['198.20.0.1', '223.255.255.1', '2002:808:808::1', '2a00:1450::1', '172.32.0.1'] as $ip) {
            self::assertTrue(PublicHost::isPublicIp($ip), $ip);
        }
    }

    public function test_with_no_proxy_configured_the_transport_goes_straight_to_the_pinned_address(): void
    {
        $restore = self::clearProxyEnv();
        [$target, $targetPort] = self::listener();

        try {
            self::send("http://127.0.0.1:{$targetPort}/", []);
        } finally {
            $restore();
        }

        self::assertReached($target, 'the request did not reach the pinned address');
    }

    public function test_a_configured_proxy_carries_the_request(): void
    {
        [$proxy, $proxyPort] = self::listener();
        [$target, $targetPort] = self::listener();

        self::send("http://127.0.0.1:{$targetPort}/", ['proxy' => "http://127.0.0.1:{$proxyPort}"]);

        self::assertReached($proxy, 'the request skipped the configured proxy');
        self::assertFalse(@stream_socket_accept($target, 0), 'the request went around the proxy');
        fclose($target);
    }

    public function test_the_proxy_follows_the_request_option_then_the_environment_as_curl_reads_it(): void
    {
        $https = new \GuzzleHttp\Psr7\Uri('https://pay.example.com/v1');
        $http = new \GuzzleHttp\Psr7\Uri('http://panel.example.com/');
        $restore = self::clearProxyEnv();

        try {
            self::assertSame('', PublicHost::proxyFor($https, null));
            self::assertSame('http://a:1', PublicHost::proxyFor($https, 'http://a:1'));
            self::assertSame('', PublicHost::proxyFor($https, ''));
            self::assertSame('http://b:2', PublicHost::proxyFor($https, [
                'https' => 'http://b:2',
                'no' => ['other.org'],
            ]));
            self::assertSame('', PublicHost::proxyFor($https, ['https' => 'http://b:2', 'no' => ['.example.com']]));

            putenv('https_proxy=http://env:3');
            putenv('NO_PROXY=panel.example.com');
            self::assertSame('http://env:3', PublicHost::proxyFor($https, null));
            self::assertSame('', PublicHost::proxyFor($http, null));

            putenv('NO_PROXY');
            putenv('ALL_PROXY=socks5h://all:4');
            self::assertSame('socks5h://all:4', PublicHost::proxyFor($http, null));

            putenv('http_proxy=http://plain:5');
            self::assertSame(
                'http://plain:5',
                PublicHost::proxyFor($http, ['https' => 'http://b:2']),
                'a scheme the array leaves out reads the environment',
            );
            self::assertSame('http://plain:5', PublicHost::proxyFor($http, ['no' => ['other.org']]));
        } finally {
            $restore();
        }
    }

    public function test_no_proxy_entries_match_as_guzzle_and_curl_match_them(): void
    {
        $corp = new \GuzzleHttp\Psr7\Uri('https://corp.example/');
        $other = new \GuzzleHttp\Psr7\Uri('https://other.example/');
        $api = new \GuzzleHttp\Psr7\Uri('https://api.example:8443/');
        $apiDefault = new \GuzzleHttp\Psr7\Uri('https://api.example/');
        $restore = self::clearProxyEnv();

        try {
            self::assertSame('', PublicHost::proxyFor($api, ['https' => 'http://p:1', 'no' => ['api.example:8443']]));
            self::assertSame('http://p:1', PublicHost::proxyFor($apiDefault, [
                'https' => 'http://p:1',
                'no' => ['api.example:8443'],
            ]));
            self::assertSame('', PublicHost::proxyFor($other, [
                'https' => 'http://p:1',
                'no' => 'a.org, other.example',
            ]));

            putenv('https_proxy=');
            putenv('HTTPS_PROXY=http://env:3');
            putenv('NO_PROXY=.corp.example other.example');
            self::assertSame('', PublicHost::proxyFor($corp, null), 'a leading dot also covers the domain itself');
            self::assertSame('', PublicHost::proxyFor($other, null), 'blanks separate entries');
            self::assertSame('http://env:3', PublicHost::proxyFor($api, null), 'an empty variable counts as unset');

            putenv('NO_PROXY=api.example:8443');
            self::assertSame('', PublicHost::proxyFor($api, null));
            self::assertSame('http://env:3', PublicHost::proxyFor($apiDefault, null));
        } finally {
            $restore();
        }
    }

    public function test_an_internationalised_name_is_looked_up_pinned_and_sent_in_its_ascii_form(): void
    {
        if (!function_exists('idn_to_ascii')) {
            self::markTestSkipped('needs the intl extension');
        }

        self::assertSame('xn--e1afmkfd.xn--p1ai', PublicHost::ascii('Пример.рф'));
        self::assertSame('pay.example.com', PublicHost::ascii('pay.example.com'));
        self::assertSame(
            'a℀b.example',
            PublicHost::ascii('a℀b.example'),
            'a name that maps to URL delimiters stays as typed',
        );
        self::assertSame(
            'https://xn--e1afmkfd.xn--p1ai:8443/a?b=c',
            PublicHost::asciiUrl('https://пример.рф:8443/a?b=c'),
        );
        self::assertNull(PublicHost::resolve('ｌｏｃａｌｈｏｓｔ'), 'the converted name is what the checks see');
        self::assertSame(['127.0.0.1'], PublicHost::addresses('１２７.０.０.１'));

        [$listener, $port] = self::listener();
        $restore = self::clearProxyEnv();
        try {
            self::send("http://пример.рф:{$port}/", [
                'curl' => [\CURLOPT_RESOLVE => ["пример.рф:{$port}:127.0.0.1"]],
            ]);
        } finally {
            $restore();
        }

        $peer = @stream_socket_accept($listener, 0);
        self::assertNotFalse($peer, 'the request did not reach the pinned address');
        $sent = (string) fread($peer, 4096);
        fclose($peer);
        fclose($listener);
        self::assertStringContainsString("Host: xn--e1afmkfd.xn--p1ai:{$port}\r\n", $sent);
    }

    /** @param array<string, mixed> $options */
    private static function send(string $url, array $options): void
    {
        $client = new \GuzzleHttp\Client(['handler' => \GuzzleHttp\HandlerStack::create(PublicHost::transport())]);
        try {
            $client->get($url, $options + ['timeout' => 0.5]);
        } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
            // The listener never answers: only whether the request reached it matters.
        }
    }

    /** @return array{0: resource, 1: int} */
    private static function listener(): array
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($listener, $errstr);

        return [$listener, (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1)];
    }

    /** @param resource $listener */
    private static function assertReached($listener, string $message): void
    {
        $peer = @stream_socket_accept($listener, 0);
        self::assertNotFalse($peer, $message);
        fclose($peer);
        fclose($listener);
    }

    /** @return \Closure(): void puts the variables back */
    private static function clearProxyEnv(): \Closure
    {
        $saved = [];
        foreach ([
            'https_proxy',
            'HTTPS_PROXY',
            'http_proxy',
            'HTTP_PROXY',
            'all_proxy',
            'ALL_PROXY',
            'no_proxy',
            'NO_PROXY',
        ] as $name) {
            $saved[$name] = getenv($name);
            putenv($name);
        }

        return static function () use ($saved): void {
            foreach ($saved as $name => $value) {
                putenv($value === false ? $name : "{$name}={$value}");
            }
        };
    }
}
