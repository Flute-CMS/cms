<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\DeliveryPolicy;
use Flute\Core\Delivery\DeliveryState;
use Flute\Core\Delivery\ServerEnvironment;
use PHPUnit\Framework\TestCase;

final class DeliveryPolicyTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/flute-delivery-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        DeliveryState::$directory = $this->directory;
        DeliveryState::forget();
    }

    protected function tearDown(): void
    {
        DeliveryState::forget();
        array_map('unlink', glob($this->directory . '/*') ?: []);
        @rmdir($this->directory);
        DeliveryState::$directory = null;
    }

    public function test_best_encoding_honours_what_the_client_refuses(): void
    {
        self::assertSame('gzip', DeliveryPolicy::best('gzip, deflate'));
        self::assertSame('deflate', DeliveryPolicy::best('gzip;q=0, deflate'));
        self::assertNull(DeliveryPolicy::best('identity'));
        self::assertNull(DeliveryPolicy::best(''));

        $brotli = function_exists('brotli_compress') ? 'br' : 'gzip';
        self::assertSame($brotli, DeliveryPolicy::best('br, gzip'));
    }

    public function test_php_compresses_until_the_check_saw_the_server_do_it(): void
    {
        self::assertSame('gzip', DeliveryPolicy::encoding('gzip'));

        DeliveryState::saveFacts([
            'page' => ['status' => 200, 'server_encoding' => 'br', 'server_encodings' => ['br']],
        ]);

        self::assertNull(
            DeliveryPolicy::encoding('br, gzip'),
            'compressing in PHP would keep the server from using brotli',
        );
        self::assertSame(
            'gzip',
            DeliveryPolicy::encoding('gzip, deflate'),
            'a plain-HTTP browser asks only gzip, which this server does not make',
        );

        DeliveryState::saveFacts([
            'page' => ['status' => 200, 'server_encoding' => 'br', 'server_encodings' => ['br', 'gzip']],
        ]);
        self::assertNull(DeliveryPolicy::encoding('gzip, deflate'));
        self::assertSame(
            'gzip',
            DeliveryPolicy::encoding('gzip', null, 'auto', html: false),
            'only pages were checked',
        );
    }

    public function test_the_setting_overrides_the_check(): void
    {
        DeliveryState::saveFacts([
            'page' => ['status' => 200, 'server_encoding' => 'br', 'server_encodings' => ['br']],
        ]);

        self::assertSame('gzip', DeliveryPolicy::encoding('gzip', null, 'php'));

        DeliveryState::forget();
        self::assertNull(DeliveryPolicy::encoding('gzip', null, 'server'));
        self::assertNull(DeliveryPolicy::encoding('gzip', null, 'off'));
    }

    public function test_the_probe_gets_the_body_as_php_made_it(): void
    {
        self::assertNull(DeliveryPolicy::encoding('gzip', DeliveryPolicy::probeToken()));
        self::assertSame(
            'gzip',
            DeliveryPolicy::encoding('gzip', 'forged'),
            'only the site itself can switch compression off',
        );
    }

    public function test_facts_of_another_version_are_not_trusted(): void
    {
        file_put_contents($this->directory . '/delivery.json', json_encode([
            'version' => '0.0.1',
            'checked_at' => time(),
            'page' => ['server_encoding' => 'br', 'server_encodings' => ['br']],
        ]));
        DeliveryState::forget();

        self::assertNull(DeliveryState::facts());
        self::assertTrue(DeliveryState::isStale());
        self::assertSame('gzip', DeliveryPolicy::encoding('gzip'));
    }

    public function test_compressed_body_decodes_back_and_a_larger_one_is_dropped(): void
    {
        $html = str_repeat('<div class="card">hello</div>', 200);

        self::assertSame($html, gzdecode((string) DeliveryPolicy::compress($html, 'gzip')));
        self::assertNull(DeliveryPolicy::compress('x', 'gzip'));
        self::assertNull(DeliveryPolicy::compress($html, 'unknown'));
    }

    public function test_early_hints_go_where_something_reads_them(): void
    {
        $fpm = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'nginx', 'SERVER_PROTOCOL' => 'HTTP/2.0'],
            'fpm-fcgi',
            false,
        );
        $cloudflare = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'nginx', 'HTTP_CF_RAY' => 'x'],
            'fpm-fcgi',
            false,
        );
        $send = function_exists('headers_send') ? DeliveryPolicy::HINTS_SEND : null;

        self::assertSame($send, DeliveryPolicy::earlyHints($fpm));
        self::assertSame($send ?? DeliveryPolicy::HINTS_LINK, DeliveryPolicy::earlyHints($cloudflare));

        self::assertNull(DeliveryPolicy::earlyHints($cloudflare, 'off'));
        self::assertSame($send ?? DeliveryPolicy::HINTS_LINK, DeliveryPolicy::earlyHints($fpm, 'on'));
    }
}
