<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Closure;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Runner\IssueSeverity;
use Flute\Core\Update\Runner\Preflight;
use Flute\Core\Update\Runner\PreflightIssue;
use Flute\Tests\Support\FluteTestCase;

final class PreflightTest extends FluteTestCase
{
    private const QUIET = ['seconds' => 10, 'bytes' => 1000, 'unkeyed_too_big' => false];

    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-preflight-' . bin2hex(random_bytes(6));
        foreach (['app/Core', 'vendor', 'public/assets/css', 'storage/app/icons/sprites'] as $dir) {
            mkdir($this->base . '/' . $dir, 0o775, true);
        }
        putenv('FLUTE_DOCKER');
    }

    protected function tearDown(): void
    {
        putenv('FLUTE_DOCKER');
        exec('chmod -R u+w ' . escapeshellarg($this->base) . ' && rm -rf ' . escapeshellarg($this->base));
    }

    public function test_a_healthy_site_has_no_issues(): void
    {
        self::assertSame([], $this->codes($this->check()));
    }

    public function test_php_version(): void
    {
        $issues = $this->check(manifest: ['php' => '>=99.0']);

        self::assertSame(['php_version'], $this->codes($issues));
        self::assertSame(IssueSeverity::Blocking, $issues[0]->severity);
    }

    public function test_extension_missing(): void
    {
        $issues = $this->check(manifest: ['extensions' => ['json', 'flute_no_such_extension']]);

        self::assertSame(['extension_missing'], $this->codes($issues));
        self::assertSame(['extension' => 'flute_no_such_extension'], $issues[0]->params);
    }

    public function test_module_packages_block_both_paths(): void
    {
        $missing = ['Shop' => ['vendor/payments']];
        foreach ([false, true] as $fromCli) {
            $issues = ( new Preflight($this->base, $this->opcache()) )->check(
                $this->manifest(),
                1000,
                $fromCli,
                self::QUIET,
                [],
                $missing,
            );

            self::assertSame(['module_packages'], $this->codes($issues));
            self::assertSame(IssueSeverity::Blocking, $issues[0]->severity);
            self::assertSame(['modules' => $missing], $issues[0]->params);
        }
    }

    public function test_disk_space(): void
    {
        self::assertSame(['disk_space'], $this->codes($this->check(archiveSize: \PHP_INT_MAX >> 2)));
    }

    public function test_parent_not_writable(): void
    {
        $this->skipAsRoot();
        chmod($this->base . '/app', 0o555);

        self::assertSame(['parent_not_writable'], $this->codes($this->check()));
    }

    public function test_dir_not_writable(): void
    {
        $this->skipAsRoot();
        chmod($this->base . '/public/assets/css', 0o555);

        $issues = $this->check();

        self::assertSame(['dir_not_writable'], $this->codes($issues));
        self::assertSame(['path' => 'public/assets/css'], $issues[0]->params);
    }

    public function test_stage_other_device(): void
    {
        $stage = $this->base . '/storage/app/update/stage';
        $deviceOf = static fn(string $path): int => $path === $stage ? 2 : 1;

        $issues = ( new Preflight($this->base, $this->opcache(), $deviceOf) )->check(
            $this->manifest(),
            1000,
            false,
            self::QUIET,
            [],
        );

        self::assertSame(['stage_other_device', 'stage_other_device', 'stage_other_device'], $this->codes($issues));
        self::assertSame([], glob($this->base . '/{,app/,storage/app/icons/}.flute-probe-*', \GLOB_BRACE) ?: []);
    }

    public function test_rename_probe_failed(): void
    {
        $this->skipAsRoot();
        mkdir($this->base . '/storage/app/update/stage', 0o775, true);
        chmod($this->base . '/storage/app/update/stage', 0o555);

        self::assertSame(
            ['rename_probe_failed', 'rename_probe_failed', 'rename_probe_failed'],
            $this->codes($this->check()),
        );
    }

    public function test_opcache_stale_blocks_the_web_path_only(): void
    {
        $stale = $this->opcache(enabled: true, validateTimestamps: false, reset: false);

        self::assertSame(['opcache_stale'], $this->codes($this->check(opcache: $stale)));
        self::assertSame([], $this->codes($this->check(opcache: $stale, fromCli: true)));
        self::assertSame([], $this->codes($this->check(opcache: $this->opcache(true, false, true))));
        self::assertSame([], $this->codes($this->check(opcache: $this->opcache(true, true, false))));
    }

    public function test_windows_refuses_the_web_path(): void
    {
        $preflight = new Preflight($this->base, $this->opcache(), osFamily: 'Windows');

        self::assertSame(['windows'], $this->codes($preflight->check($this->manifest(), 1000, false, self::QUIET, [])));
        self::assertSame([], $this->codes($preflight->check($this->manifest(), 1000, true, self::QUIET, [])));
    }

    public function test_docker_image(): void
    {
        putenv('FLUTE_DOCKER=1');

        self::assertSame(['docker_image'], $this->codes($this->check(fromCli: true)));
    }

    public function test_dump_too_long(): void
    {
        $slow = ['seconds' => 600, 'bytes' => 1000, 'unkeyed_too_big' => false];
        $huge = ['seconds' => 60, 'bytes' => 3 << 30, 'unkeyed_too_big' => false];

        self::assertSame(['dump_too_long'], $this->codes($this->check(forecast: $slow)));
        self::assertSame([], $this->codes($this->check(forecast: $slow, fromCli: true)));
        self::assertSame(['dump_too_long'], $this->codes($this->check(forecast: $huge, fromCli: true)));
    }

    public function test_table_without_key_too_big(): void
    {
        $forecast = ['seconds' => 30, 'bytes' => 1000, 'unkeyed_too_big' => true];

        self::assertSame(['table_without_key_too_big'], $this->codes($this->check(forecast: $forecast)));
        self::assertSame([], $this->codes($this->check(forecast: $forecast, fromCli: true)));
    }

    public function test_local_changes_is_a_warning(): void
    {
        $issues = $this->check(localChanges: ['app/Core/App.php']);

        self::assertSame(['local_changes'], $this->codes($issues));
        self::assertSame(IssueSeverity::Warning, $issues[0]->severity);
        self::assertSame(['files' => ['app/Core/App.php']], $issues[0]->params);
    }

    public function test_restrict_api_detected_by_call_not_ini(): void
    {
        $source = (string) file_get_contents(self::projectPath('app/Core/Update/Runner/Preflight.php'));

        self::assertStringNotContainsString("ini_get('opcache.", $source);
        self::assertStringContainsString('opcache_get_status(false)', $source);
    }

    public function test_a_restore_checks_the_site_but_not_the_dump(): void
    {
        $this->skipAsRoot();
        chmod($this->base . '/app', 0o555);
        $missing = ['Shop' => ['vendor/payments']];

        $issues = ( new Preflight(
            $this->base,
            $this->opcache(enabled: true, validateTimestamps: false, reset: false),
        ) )->checkRestore($this->manifest(), 1000, false, $missing);

        self::assertSame(['opcache_stale', 'parent_not_writable', 'module_packages'], $this->codes($issues));
    }

    public function test_a_restore_needs_room_for_what_it_copies_back(): void
    {
        $issues = ( new Preflight($this->base, $this->opcache()) )->checkRestore(
            $this->manifest(),
            \PHP_INT_MAX >> 2,
            false,
            [],
        );

        self::assertSame(['disk_space'], $this->codes($issues));
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array{seconds: int, bytes: int, unkeyed_too_big: bool} $forecast
     * @param list<string> $localChanges
     * @return list<PreflightIssue>
     */
    private function check(
        array $manifest = [],
        int $archiveSize = 1000,
        bool $fromCli = false,
        array $forecast = self::QUIET,
        array $localChanges = [],
        ?Closure $opcache = null,
    ): array {
        return ( new Preflight($this->base, $opcache ?? $this->opcache()) )->check(
            $this->manifest($manifest),
            $archiveSize,
            $fromCli,
            $forecast,
            $localChanges,
        );
    }

    /** @param array<string, mixed> $override */
    private function manifest(array $override = []): ReleaseManifest
    {
        return ReleaseManifest::fromArray(
            $override
            + [
                'format' => 1,
                'version' => '2.0.1',
                'channel' => 'stable',
                'min_from' => '2.0.0',
                'php' => '>=8.2',
                'extensions' => ['json'],
                'owned' => [
                    'dirs' => ['app/Core', 'vendor'],
                    'trees' => ['public/assets'],
                    'files' => ['public/index.php', 'flute'],
                    'data' => ['storage/app/icons/sprites'],
                    'seed_if_absent' => ['public/.htaccess'],
                ],
                'files' => [
                    'app/Core/App.php' => hash('sha256', '<?php'),
                    'public/assets/css/app.css' => hash('sha256', 'body{}'),
                    'public/assets/js/new/app.js' => hash('sha256', ''),
                ],
                'migrations' => [],
            ],
        );
    }

    private function skipAsRoot(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root writes into a directory without write permission');
        }
    }

    private function opcache(bool $enabled = false, bool $validateTimestamps = true, bool $reset = true): Closure
    {
        return static fn(): array => [
            'enabled' => $enabled,
            'validate_timestamps' => $validateTimestamps,
            'reset' => $reset,
        ];
    }

    /**
     * @param list<PreflightIssue> $issues
     * @return list<string>
     */
    private function codes(array $issues): array
    {
        return array_map(static fn(PreflightIssue $issue): string => $issue->code, $issues);
    }
}
