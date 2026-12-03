<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\RuntimeAdvisor;
use PHPUnit\Framework\TestCase;

final class RuntimeAdvisorTest extends TestCase
{
    private static function good(array $ini = [], array $more = []): array
    {
        return $more
        + [
            'ini' => $ini
                + [
                    'memory_limit' => '256M',
                    'max_execution_time' => '60',
                    'upload_max_filesize' => '64M',
                    'post_max_size' => '64M',
                    'opcache.enable' => '1',
                    'opcache.validate_timestamps' => '0',
                    'opcache.memory_consumption' => '256',
                    'opcache.max_accelerated_files' => '20000',
                    'opcache.interned_strings_buffer' => '16',
                    'opcache.jit_buffer_size' => '64M',
                    'realpath_cache_size' => '4096K',
                    'realpath_cache_ttl' => '600',
                    'expose_php' => '0',
                    'display_errors' => '0',
                ],
            'opcache' => ['opcache_enabled' => true, 'jit' => ['buffer_size' => 67108864]],
            'development' => false,
            'docker' => false,
            'performance' => true,
            'cache_driver' => 'redis',
            'cache_adapter' => 'Flute\Core\Cache\Adapters\RedisAdapterCacheDriver',
            'sapi' => 'fpm-fcgi',
            'os' => 'Linux',
            'svg_without_renderer' => false,
            's3_without_sdk' => false,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function byKey(array $runtime): array
    {
        return array_column(RuntimeAdvisor::advise($runtime), null, 'key');
    }

    public function test_a_tuned_php_has_nothing_to_fix(): void
    {
        self::assertSame([], RuntimeAdvisor::advise(self::good()));
    }

    public function test_svg_logo_without_librsvg_gets_a_fix_for_the_os(): void
    {
        $linux = self::byKey(self::good(more: ['svg_without_renderer' => true]))['svg_renderer'];
        self::assertSame('notice', $linux['severity']);
        self::assertSame('shell', $linux['fix']['target']);
        self::assertStringContainsString('librsvg2-bin', $linux['fix']['snippet']);

        $mac = self::byKey(self::good(more: ['svg_without_renderer' => true, 'os' => 'Darwin']))['svg_renderer'];
        self::assertSame('brew', $mac['fix']['target']);
        self::assertStringContainsString('without librsvg', $mac['fix']['snippet']);
    }

    public function test_s3_disk_without_its_sdk_gets_the_composer_command(): void
    {
        $finding = self::byKey(self::good(more: ['s3_without_sdk' => true]))['storage_sdk'];

        self::assertSame('warning', $finding['severity']);
        self::assertStringContainsString('composer require league/flysystem-aws-s3-v3', $finding['fix']['snippet']);
    }

    public function test_opcache_missing_or_off_is_a_warning_with_its_ini_lines(): void
    {
        $missing = self::byKey(self::good(more: ['opcache' => null]));
        self::assertSame('warning', $missing['opcache']['severity']);
        self::assertSame('php.ini', $missing['opcache']['fix']['target']);
        self::assertArrayHasKey('jit_no_opcache', $missing);

        self::assertArrayHasKey('opcache', self::byKey(self::good(more: ['opcache' => ['opcache_enabled' => false]])));
    }

    public function test_a_hidden_opcache_status_falls_back_to_the_ini_switch(): void
    {
        self::assertArrayNotHasKey('opcache', self::byKey(self::good(more: ['opcache' => false])));
        self::assertArrayHasKey('opcache', self::byKey(self::good(['opcache.enable' => '0'], ['opcache' => false])));
    }

    public function test_production_timestamps_and_small_buffers_are_named_with_values(): void
    {
        $found = self::byKey(self::good([
            'opcache.validate_timestamps' => '1',
            'opcache.memory_consumption' => '64',
            'opcache.max_accelerated_files' => '4000',
        ]));

        self::assertSame('opcache.validate_timestamps = 0', $found['opcache_validate']['fix']['snippet']);
        self::assertSame('64', $found['opcache_memory']['params']['value']);
        self::assertSame('4000', $found['opcache_files']['params']['value']);
        $dev = self::byKey(self::good(['opcache.validate_timestamps' => '1'], ['development' => true]));
        self::assertArrayNotHasKey('opcache_validate', $dev);
    }

    public function test_the_docker_image_keeps_its_timestamp_checks_without_advice(): void
    {
        $checked = ['opcache.validate_timestamps' => '1'];

        self::assertArrayHasKey('opcache_validate', self::byKey(self::good($checked)));
        self::assertArrayNotHasKey('opcache_validate', self::byKey(self::good($checked, ['docker' => true])));
    }

    public function test_jit_counts_the_live_buffer_then_the_ini(): void
    {
        $off = ['opcache_enabled' => true, 'jit' => ['buffer_size' => 0]];

        self::assertArrayHasKey(
            'jit',
            self::byKey(self::good(['opcache.jit_buffer_size' => '0'], ['opcache' => $off])),
        );
        self::assertArrayNotHasKey('jit', self::byKey(self::good(more: ['opcache' => $off])));
        self::assertArrayNotHasKey(
            'jit',
            self::byKey(self::good(['opcache.jit_buffer_size' => false], [
                'opcache' => ['opcache_enabled' => true],
            ])),
        );
    }

    public function test_sizes_are_read_with_their_units(): void
    {
        $found = self::byKey(self::good([
            'memory_limit' => '64M',
            'upload_max_filesize' => '1G',
            'post_max_size' => '2M',
            'realpath_cache_size' => '16K',
            'realpath_cache_ttl' => '120',
        ]));

        self::assertSame('64M', $found['memory_limit']['params']['value']);
        self::assertArrayNotHasKey('upload_max_filesize', $found);
        self::assertArrayHasKey('post_max_size', $found);
        self::assertArrayHasKey('realpath_cache', $found);
        self::assertArrayHasKey('realpath_cache_ttl', $found);
        self::assertArrayNotHasKey('memory_limit', self::byKey(self::good(['memory_limit' => '-1'])));
        self::assertArrayNotHasKey('memory_limit', self::byKey(self::good(['memory_limit' => '1G'])));
    }

    public function test_the_cache_backend_names_files_array_and_a_silent_fallback(): void
    {
        self::assertSame(
            'warning',
            self::byKey(self::good(more: ['cache_driver' => 'file']))['cache_file']['severity'],
        );
        self::assertSame(
            'danger',
            self::byKey(self::good(more: ['cache_driver' => 'array']))['cache_array']['severity'],
        );

        self::assertSame(
            'warning',
            self::byKey(self::good(more: [
                'cache_driver' => 'apcu',
                'cache_adapter' => 'Flute\Core\Cache\Adapters\ApcuAdapterCacheDriver',
            ]))['cache_apcu']['severity'],
        );

        $fallback = self::byKey(self::good(more: [
            'cache_adapter' => 'Flute\Core\Cache\Adapters\FileSystemAdapterCacheDriver',
        ]));
        self::assertSame('redis', $fallback['cache_fallback']['params']['driver']);
    }

    public function test_mod_php_performance_mode_and_leaky_errors(): void
    {
        $found = self::byKey(self::good(['display_errors' => '1', 'expose_php' => '1'], [
            'sapi' => 'apache2handler',
            'performance' => false,
        ]));

        self::assertSame('danger', $found['display_errors']['severity']);
        self::assertArrayHasKey('expose_php', $found);
        self::assertArrayHasKey('sapi', $found);
        self::assertArrayHasKey('performance_mode', $found);
    }

    public function test_frankenphp_gets_caddyfile_php_ini_lines_instead_of_a_php_ini(): void
    {
        $found = self::byKey(self::good(['memory_limit' => '64M', 'opcache.validate_timestamps' => '1'], [
            'opcache' => null,
            'sapi' => 'frankenphp',
        ]));

        self::assertSame('caddy', $found['memory_limit']['fix']['target']);
        self::assertSame(
            "{\n    frankenphp {\n        php_ini memory_limit 256M\n    }\n}",
            $found['memory_limit']['fix']['snippet'],
        );
        self::assertSame(
            "{\n    frankenphp {\n        php_ini opcache.enable 1\n    }\n}",
            $found['opcache']['fix']['snippet'],
        );
    }
}
