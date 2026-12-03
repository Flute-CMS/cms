<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\DeliveryAdvisor;
use Flute\Core\Delivery\DeliveryPolicy;
use Flute\Core\Delivery\ServerEnvironment;
use PHPUnit\Framework\TestCase;

final class DeliveryAdvisorTest extends TestCase
{
    private const PHP = ['zlib_output' => false, 'development' => false, 'hints' => null];

    /** @return array<string, mixed> */
    private static function facts(array $page = [], array $more = []): array
    {
        return $more
        + [
            'page' => $page
                + [
                    'status' => 200,
                    'server_encoding' => null,
                    'cache_control' => 'must-revalidate, no-cache, private',
                    'etag' => true,
                    'revalidated' => true,
                ],
            'final_encoding' => 'gzip',
            'double' => false,
            'asset' => [
                'url' => 'x',
                'status' => 200,
                'encoding' => 'br',
                'cache_control' => 'public, max-age=31536000, immutable',
            ],
        ];
    }

    private static function nginx(array $server = []): ServerEnvironment
    {
        return ServerEnvironment::detect(
            $server + ['SERVER_SOFTWARE' => 'nginx/1.27', 'SERVER_PROTOCOL' => 'HTTP/2.0', 'HTTPS' => 'on'],
            'fpm-fcgi',
            false,
        );
    }

    /** @return array<string, array<string, mixed>> */
    private static function byKey(array $findings): array
    {
        return array_column($findings, null, 'key');
    }

    public function test_gzip_from_php_on_nginx_suggests_brotli_with_nginx_lines(): void
    {
        $found = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts(), self::PHP));

        self::assertSame('environment', array_key_first($found));
        self::assertSame('nginx + PHP-FPM', $found['environment']['params']['server']);
        self::assertSame(DeliveryAdvisor::NOTICE, $found['html_brotli']['severity']);
        self::assertSame('nginx', $found['html_brotli']['fix']['target']);
        self::assertStringContainsString('brotli on;', $found['html_brotli']['fix']['snippet']);
        self::assertSame(DeliveryAdvisor::OK, $found['asset_ok']['severity']);
        self::assertSame(DeliveryAdvisor::OK, $found['html_revalidate']['severity']);
        self::assertArrayNotHasKey('http2', $found);
        self::assertArrayHasKey('hints_unavailable', $found);
    }

    public function test_server_compression_is_reported_as_done(): void
    {
        $found = self::byKey(DeliveryAdvisor::advise(
            self::nginx(),
            self::facts(['server_encoding' => 'br'], ['final_encoding' => 'br']),
            self::PHP,
        ));

        self::assertSame(DeliveryAdvisor::OK, $found['html_by_server']['severity']);
        self::assertArrayNotHasKey('html_brotli', $found);
    }

    public function test_double_compression_is_the_loudest_finding(): void
    {
        $found = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], ['double' => true]), [
            'zlib_output' => true,
        ] + self::PHP));

        self::assertSame(DeliveryAdvisor::DANGER, $found['double_compression']['severity']);
        self::assertSame('php.ini', $found['zlib_output']['fix']['target']);
        self::assertSame('zlib.output_compression = Off', $found['zlib_output']['fix']['snippet']);
    }

    public function test_apache_that_ignores_htaccess_gets_the_allowoverride_lines(): void
    {
        $apache = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'Apache/2.4', 'SERVER_PROTOCOL' => 'HTTP/1.1'],
            'fpm-fcgi',
            false,
        );
        $found = self::byKey(DeliveryAdvisor::advise(
            $apache,
            self::facts([], [
                'asset' => ['url' => 'x', 'status' => 200, 'encoding' => null, 'cache_control' => 'max-age=0'],
            ]),
            self::PHP,
        ));

        self::assertSame(DeliveryAdvisor::WARNING, $found['asset_cache']['severity']);
        self::assertSame('max-age=0', $found['asset_cache']['params']['value']);
        self::assertStringContainsString('AllowOverride All', $found['asset_cache']['fix']['snippet']);
        self::assertArrayHasKey('asset_uncompressed', $found);
        self::assertSame('apache', $found['http2']['fix']['target']);
    }

    public function test_a_proxy_that_eats_the_etag_or_the_304_is_named(): void
    {
        $cloudflare = self::nginx(['HTTP_CF_RAY' => 'x']);

        $noEtag = self::byKey(DeliveryAdvisor::advise(
            $cloudflare,
            self::facts(['etag' => false, 'revalidated' => null]),
            self::PHP,
        ));
        self::assertSame('cloudflare', $noEtag['html_etag']['params']['edge']);

        $no304 = self::byKey(DeliveryAdvisor::advise($cloudflare, self::facts(['revalidated' => false]), self::PHP));
        self::assertArrayHasKey('html_304', $no304);

        $rewritten = self::byKey(DeliveryAdvisor::advise(
            $cloudflare,
            self::facts(['cache_control' => 'public, max-age=14400']),
            self::PHP,
        ));
        self::assertSame('public, max-age=14400', $rewritten['html_cache_header']['params']['value']);
    }

    public function test_hints_follow_the_policy(): void
    {
        $cloudflare = self::nginx(['HTTP_CF_RAY' => 'x']);

        $link = self::byKey(DeliveryAdvisor::advise($cloudflare, self::facts(), ['hints' => DeliveryPolicy::HINTS_LINK]
        + self::PHP));
        self::assertSame(DeliveryAdvisor::NOTICE, $link['hints_cloudflare']['severity']);

        $sent = self::byKey(DeliveryAdvisor::advise($cloudflare, self::facts(), ['hints' => DeliveryPolicy::HINTS_SEND]
        + self::PHP));
        self::assertArrayHasKey('hints_103', $sent);

        $franken = ServerEnvironment::detect(['SERVER_PROTOCOL' => 'HTTP/1.1'], 'frankenphp', false);
        self::assertArrayHasKey(
            'hints_need_http2',
            self::byKey(DeliveryAdvisor::advise($franken, self::facts(), self::PHP)),
        );
    }

    public function test_without_a_check_there_is_one_honest_line(): void
    {
        $unchecked = self::byKey(DeliveryAdvisor::advise(self::nginx(), null, self::PHP));
        self::assertArrayHasKey('unchecked', $unchecked);
        self::assertArrayNotHasKey('html_by_php', $unchecked);

        $failed = self::byKey(DeliveryAdvisor::advise(self::nginx(), ['error' => 'unreachable'], self::PHP));
        self::assertSame('unreachable', $failed['probe_failed']['params']['reason']);

        $redirect = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts(['status' => 302]), self::PHP));
        self::assertSame('302', $redirect['probe_status']['params']['status']);
    }

    public function test_the_builtin_server_is_flagged_outside_development(): void
    {
        $builtin = ServerEnvironment::detect([], 'cli-server', false);

        self::assertArrayHasKey('builtin_server', self::byKey(DeliveryAdvisor::advise($builtin, null, self::PHP)));
        self::assertArrayNotHasKey('builtin_server', self::byKey(DeliveryAdvisor::advise($builtin, null, [
            'development' => true,
        ] + self::PHP)));
    }

    public function test_every_finding_has_both_texts_in_russian_and_english(): void
    {
        $ru = require dirname(__DIR__, 4) . '/i18n/ru/delivery.php';
        $en = require dirname(__DIR__, 4) . '/i18n/en/delivery.php';
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/app/Core/Delivery/DeliveryAdvisor.php');
        preg_match_all("~self::item\\('([a-z0-9_]+)'~", $source, $m);

        foreach (array_unique($m[1]) as $key) {
            foreach (['ru' => $ru, 'en' => $en] as $locale => $texts) {
                self::assertArrayHasKey('title', $texts[$key] ?? [], $locale . ': ' . $key);
                self::assertArrayHasKey('text', $texts[$key], $locale . ': ' . $key);
            }
        }
    }

    public function test_pictures_need_gd_a_writable_folder_and_the_right_type(): void
    {
        $php = ['image_formats' => ['webp'], 'variants_writable' => false] + self::PHP;
        $image = [
            'path' => 'assets/img/cache/sizes/abc-360.avif',
            'status' => 200,
            'type' => 'text/plain',
            'cache_control' => 'max-age=604800',
        ];
        $found = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], ['image' => $image]), $php));

        self::assertSame(DeliveryAdvisor::NOTICE, $found['images_no_avif']['severity']);
        self::assertSame('shell', $found['variants_unwritable']['fix']['target']);
        self::assertSame('text/plain', $found['avif_type']['params']['type']);
        self::assertStringContainsString('image/avif  avif;', $found['avif_type']['fix']['snippet']);
        self::assertStringContainsString('/assets/img/cache/sizes/', $found['variants_cache']['fix']['snippet']);

        $good = ['image_formats' => ['avif', 'webp'], 'variants_writable' => true] + self::PHP;
        $fine = ['type' => 'image/avif', 'cache_control' => 'public, max-age=31536000, immutable'] + $image;
        $ok = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], ['image' => $fine]), $good));
        self::assertSame('avif, webp', $ok['images_ok']['params']['formats']);
        self::assertArrayNotHasKey('avif_type', $ok);
        self::assertArrayNotHasKey('variants_cache', $ok);

        $none = self::byKey(DeliveryAdvisor::advise(self::nginx(), null, ['image_formats' => []] + $good));
        self::assertSame(DeliveryAdvisor::WARNING, $none['images_no_gd']['severity']);
    }

    public function test_a_picture_on_the_storage_disk_gets_no_web_server_advice(): void
    {
        $php = ['image_formats' => ['avif', 'webp'], 'variants_writable' => true] + self::PHP;
        $image = [
            'path' => 'assets/img/cache/sizes/delivery-probe.avif',
            'status' => 200,
            'type' => 'application/octet-stream',
            'cache_control' => null,
            'server' => 'MinIO',
            'remote' => true,
        ];
        $found = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], ['image' => $image]), $php));

        self::assertNull($found['avif_type']['fix']);
        self::assertArrayNotHasKey('variants_cache', $found);

        $fine = ['type' => 'image/avif'] + $image;
        $ok = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], ['image' => $fine]), $php));
        self::assertArrayNotHasKey('avif_type', $ok);
        self::assertArrayNotHasKey('variants_cache', $ok);
    }

    public function test_private_files_readable_by_anyone_are_a_danger_with_the_bucket_policy(): void
    {
        $exposed = ['private_public' => ['folders' => 'private/, backups/', 'policy' => '{"Resource":"x/assets/*"}']];
        $found = self::byKey(DeliveryAdvisor::advise(self::nginx(), self::facts([], $exposed), self::PHP));

        self::assertSame(DeliveryAdvisor::DANGER, $found['private_public']['severity']);
        self::assertSame('private/, backups/', $found['private_public']['params']['folders']);
        self::assertStringContainsString('assets/*', $found['private_public']['fix']['snippet']);

        $closed = self::byKey(DeliveryAdvisor::advise(
            self::nginx(),
            self::facts([], ['private_public' => null]),
            self::PHP,
        ));
        self::assertArrayNotHasKey('private_public', $closed);
    }

    public function test_http_1_and_unwritable_folders_are_known_before_any_self_check(): void
    {
        $plain = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'nginx/1.27', 'SERVER_PROTOCOL' => 'HTTP/1.1'],
            'fpm-fcgi',
            false,
        );
        $found = self::byKey(DeliveryAdvisor::advise(
            $plain,
            null,
            self::PHP
            + [
                'state_writable' => false,
                'assets_writable' => false,
            ],
        ));

        self::assertSame('nginx', $found['http2']['fix']['target']);
        self::assertSame('storage/app', $found['state_unwritable']['params']['path']);
        self::assertSame('shell', $found['assets_unwritable']['fix']['target']);
        self::assertArrayNotHasKey('state_unwritable', self::byKey(DeliveryAdvisor::advise($plain, null, self::PHP)));
    }

    public function test_caddy_compressing_assets_on_the_fly_beside_br_copies_is_told_to_send_them(): void
    {
        $env = ServerEnvironment::detect(['SERVER_PROTOCOL' => 'HTTP/2.0', 'HTTPS' => 'on'], 'frankenphp', true);
        $asset = ['url' => 'x', 'status' => 200, 'cache_control' => 'public, max-age=31536000, immutable'];

        $onTheFly = self::byKey(DeliveryAdvisor::advise(
            $env,
            self::facts(more: [
                'asset' => $asset + ['encoding' => 'zstd', 'br_copy' => true],
            ]),
            self::PHP,
        ));
        self::assertSame('zstd', $onTheFly['asset_precompressed']['params']['encoding']);
        self::assertStringContainsString(
            'precompressed br zstd gzip',
            $onTheFly['asset_precompressed']['fix']['snippet'],
        );
        self::assertArrayNotHasKey('asset_ok', $onTheFly);

        foreach ([['encoding' => 'br', 'br_copy' => true], ['encoding' => 'zstd', 'br_copy' => false]] as $more) {
            $found = self::byKey(DeliveryAdvisor::advise(
                $env,
                self::facts(more: ['asset' => $asset + $more]),
                self::PHP,
            ));
            self::assertArrayNotHasKey('asset_precompressed', $found);
            self::assertArrayHasKey('asset_ok', $found);
        }
    }

    public function test_static_files_served_by_a_front_nginx_get_nginx_lines_under_apache(): void
    {
        $apache = ServerEnvironment::detect(
            ['SERVER_SOFTWARE' => 'Apache/2.4', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'HTTP_X_FORWARDED_FOR' => '10.0.0.1'],
            'cgi-fcgi',
            false,
        );
        $found = self::byKey(DeliveryAdvisor::advise(
            $apache,
            self::facts([], [
                'asset' => [
                    'url' => 'x',
                    'status' => 200,
                    'encoding' => 'gzip',
                    'cache_control' => 'max-age=2592000',
                    'server' => 'nginx/1.30.5',
                ],
            ]),
            self::PHP,
        ));

        self::assertSame('nginx', $found['asset_cache']['fix']['target']);
    }
}
