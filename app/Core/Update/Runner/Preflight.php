<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Closure;
use Composer\Semver\Semver;
use Flute\Core\Update\Package\ReleaseManifest;
use Throwable;

/** What stops an engine update on this server, checked before anything is downloaded into the site. */
final class Preflight
{
    private const WEB_DUMP_SECONDS = 300;

    private const CLI_DUMP_SECONDS = 900;

    private const CLI_DUMP_BYTES = 2 << 30;

    private readonly Closure $opcache;

    private readonly Closure $deviceOf;

    /**
     * @param (Closure(): array{enabled: bool, validate_timestamps: bool, reset: bool})|null $opcache
     * @param (Closure(string): int)|null $deviceOf device number of a path
     */
    public function __construct(
        private readonly string $basePath,
        ?Closure $opcache = null,
        ?Closure $deviceOf = null,
        private readonly string $osFamily = \PHP_OS_FAMILY,
    ) {
        $this->opcache = $opcache ?? self::probeOpcache(...);
        $this->deviceOf = $deviceOf ?? static function (string $path): int {
            $stat = @stat($path);

            return $stat === false ? -1 : $stat['dev'];
        };
    }

    /**
     * @param array{seconds: int, bytes: int, unkeyed_too_big: bool} $forecast PdoDumper::forecast()
     * @param list<string> $localChanges what Stager::modified() found
     * @param array<string, list<string>> $modulePackages module key => composer packages the release's vendor lacks
     * @return list<PreflightIssue>
     */
    public function check(
        ReleaseManifest $manifest,
        int $archiveSize,
        bool $fromCli,
        array $forecast,
        array $localChanges,
        array $modulePackages = [],
    ): array {
        $issues = [
            ...$this->site($manifest, 3 * $archiveSize, $fromCli, $modulePackages),
            ...$this->dump($forecast, $fromCli),
        ];

        if ($localChanges !== []) {
            $issues[] = new PreflightIssue('local_changes', IssueSeverity::Warning, ['files' => $localChanges]);
        }

        return $issues;
    }

    /**
     * A restore of a parked version downloads, dumps and migrates nothing, but renames and writes the same paths.
     *
     * @param int $bytes what the restore copies back into the site
     * @param array<string, list<string>> $modulePackages module key => composer packages the parked vendor lacks
     * @return list<PreflightIssue>
     */
    public function checkRestore(ReleaseManifest $manifest, int $bytes, bool $fromCli, array $modulePackages): array
    {
        return $this->site($manifest, $bytes, $fromCli, $modulePackages);
    }

    /**
     * @param array<string, list<string>> $modulePackages
     * @return list<PreflightIssue>
     */
    private function site(ReleaseManifest $manifest, int $need, bool $fromCli, array $modulePackages): array
    {
        $issues = [...$this->runtime($manifest, $fromCli), ...$this->disk($need)];

        foreach ($this->parents($manifest) as $parent) {
            $issues = [...$issues, ...$this->parent($parent)];
        }

        foreach ($this->writtenDirs($manifest) as $dir) {
            if (!is_writable($this->path($dir))) {
                $issues[] = self::blocking('dir_not_writable', ['path' => $dir]);
            }
        }

        // vendor is swapped whole: what an installed module added to it would be gone, on either path.
        if ($modulePackages !== []) {
            $issues[] = self::blocking('module_packages', ['modules' => $modulePackages]);
        }

        return $issues;
    }

    /** @return list<PreflightIssue> */
    private function runtime(ReleaseManifest $manifest, bool $fromCli): array
    {
        $issues = [];
        if (!self::satisfies(
            \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION . '.' . \PHP_RELEASE_VERSION,
            $manifest->php,
        )) {
            $issues[] = self::blocking('php_version', ['required' => $manifest->php, 'current' => \PHP_VERSION]);
        }

        foreach ($manifest->extensions as $extension) {
            if (!extension_loaded($extension)) {
                $issues[] = self::blocking('extension_missing', ['extension' => $extension]);
            }
        }

        if (getenv('FLUTE_DOCKER') === '1') {
            $issues[] = self::blocking('docker_image');
        }

        if ($fromCli) {
            return $issues;
        }

        if ($this->osFamily === 'Windows') {
            $issues[] = self::blocking('windows');
        }

        $opcache = ( $this->opcache )();
        if ($opcache['enabled'] && !$opcache['validate_timestamps'] && !$opcache['reset']) {
            $issues[] = self::blocking('opcache_stale');
        }

        return $issues;
    }

    /** @return list<PreflightIssue> */
    private function disk(int $need): array
    {
        $free = @disk_free_space($this->path('storage'));
        if ($free !== false && $free < $need) {
            return [self::blocking('disk_space', ['need' => $need, 'free' => (int) $free])];
        }

        return [];
    }

    /**
     * A parked dir stays beside the live one, so its parent takes two renames and must share the stage's device.
     *
     * @return list<PreflightIssue>
     */
    private function parent(string $parent): array
    {
        $dir = $this->path($parent);
        if (!is_dir($dir)) {
            return [];
        }

        if (!is_writable($dir)) {
            return [self::blocking('parent_not_writable', ['path' => $parent])];
        }

        $stage = $this->path(Stager::ROOT . 'stage');
        if (!is_dir($stage) && !@mkdir($stage, 0o775, true) && !is_dir($stage)) {
            return [self::blocking('dir_not_writable', ['path' => Stager::ROOT . 'stage'])];
        }

        if (( $this->deviceOf )($stage) !== ( $this->deviceOf )($dir)) {
            return [self::blocking('stage_other_device', ['path' => $parent])];
        }

        $probe = '/.flute-probe-' . bin2hex(random_bytes(4));
        $renamed = @mkdir($stage . $probe) && @rename($stage . $probe, $dir . $probe);
        $back = $renamed && @rename($dir . $probe, $stage . $probe);
        @rmdir($stage . $probe);
        @rmdir($dir . $probe);

        return $back ? [] : [self::blocking('rename_probe_failed', ['path' => $parent])];
    }

    /**
     * @param array{seconds: int, bytes: int, unkeyed_too_big: bool} $forecast
     * @return list<PreflightIssue>
     */
    private function dump(array $forecast, bool $fromCli): array
    {
        $issues = [];
        $tooLong = $fromCli
            ? $forecast['seconds'] > self::CLI_DUMP_SECONDS || $forecast['bytes'] > self::CLI_DUMP_BYTES
            : $forecast['seconds'] > self::WEB_DUMP_SECONDS;
        if ($tooLong) {
            $issues[] = self::blocking('dump_too_long', [
                'seconds' => $forecast['seconds'],
                'bytes' => $forecast['bytes'],
            ]);
        }

        if (!$fromCli && $forecast['unkeyed_too_big']) {
            $issues[] = self::blocking('table_without_key_too_big');
        }

        return $issues;
    }

    /** @return list<string> */
    private function parents(ReleaseManifest $manifest): array
    {
        $parents = [];
        foreach ([...$manifest->owned['dirs'], ...$manifest->owned['data']] as $path) {
            $parents[] = dirname($path) === '.' ? '' : dirname($path);
        }

        return array_values(array_unique($parents));
    }

    /**
     * Existing dirs the files, trees and seed steps write into: per file, unlike the renamed dirs.
     *
     * @return list<string>
     */
    private function writtenDirs(ReleaseManifest $manifest): array
    {
        $paths = [...$manifest->owned['files'], ...$manifest->owned['seed_if_absent']];
        foreach (array_keys($manifest->files) as $path) {
            foreach ($manifest->owned['trees'] as $tree) {
                if (str_starts_with((string) $path, $tree . '/')) {
                    $paths[] = (string) $path;
                }
            }
        }

        $dirs = [];
        foreach ($paths as $path) {
            $dir = dirname($path) === '.' ? '' : dirname($path);
            while (!is_dir($this->path($dir)) && $dir !== '') {
                $dir = dirname($dir) === '.' ? '' : dirname($dir);
            }
            $dirs[$dir] = true;
        }

        return array_map(strval(...), array_keys($dirs));
    }

    /**
     * Under FPM `ini_get()` of opcache keys shows other pools' values: the API is asked instead, and a
     * restricted API is found by its warning. Unknown counts as the worst case.
     *
     * @return array{enabled: bool, validate_timestamps: bool, reset: bool}
     */
    private static function probeOpcache(): array
    {
        error_clear_last();
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $restricted = $status === false && str_contains((string) ( error_get_last()['message'] ?? '' ), 'restrict_api');
        $config = !$restricted && function_exists('opcache_get_configuration') ? @opcache_get_configuration() : false;
        $directives = is_array($config) ? (array) $config['directives'] : [];
        $disabled = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));

        return [
            'enabled' => $restricted || is_array($status) && (bool) ( $status['opcache_enabled'] ?? false ),
            'validate_timestamps' => (bool) ( $directives['opcache.validate_timestamps'] ?? false ),
            'reset' => !$restricted && function_exists('opcache_reset') && !in_array('opcache_reset', $disabled, true),
        ];
    }

    private static function satisfies(string $version, string $constraint): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $params */
    private static function blocking(string $code, array $params = []): PreflightIssue
    {
        return new PreflightIssue($code, IssueSeverity::Blocking, $params);
    }

    private function path(string $relative): string
    {
        return rtrim($this->basePath, '/') . ( $relative === '' ? '' : '/' . $relative );
    }
}
