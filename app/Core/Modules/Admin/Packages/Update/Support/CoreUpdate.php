<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

use Flute\Core\App;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\AppSteps;
use Flute\Core\Update\Runner\FeedRelease;
use Flute\Core\Update\Runner\IssueSeverity;
use Flute\Core\Update\Runner\LocalFeed;
use Flute\Core\Update\Runner\PlatformFeed;
use Flute\Core\Update\Runner\PreflightIssue;
use Flute\Core\Update\Runner\UpdateStarter;
use Flute\Core\Update\Security\ReleaseKeys;
use FluteUpdateRunner;
use Throwable;

/** The engine update as the update center shows and starts it: release from the feed, preflight, journal, token. */
final class CoreUpdate
{
    private const TOKEN = 'admin.update.core_token';

    private const CHECKS = 'admin.update.core_checks';

    /** Issues the server cannot fix by itself but the command line can: it skips the web opcache and limits. */
    public const CLI_FIXES = ['opcache_stale', 'windows', 'dump_too_long', 'table_without_key_too_big'];

    /** Solved by updating without a dump first. */
    public const DUMP_ISSUES = ['dump_too_long', 'table_without_key_too_big'];

    /** The archive, its unpacked copy and the version it replaces. */
    public const DISK_FACTOR = 3;

    public function __construct(
        private readonly string $basePath = \BASE_PATH,
    ) {
    }

    public function starter(): UpdateStarter
    {
        return new UpdateStarter($this->basePath);
    }

    public function release(): ?FeedRelease
    {
        return LocalFeed::configured($this->basePath)->latestFor(
            (string) config('app.update_channel', 'stable'),
            App::VERSION,
        );
    }

    public function feed(): PlatformFeed
    {
        return app(PlatformFeed::class);
    }

    /**
     * The platform's release that is still to be downloaded.
     *
     * @return array<string, mixed>|null
     */
    public function offered(): ?array
    {
        $row = $this->feed()->known((string) config('app.update_channel', 'stable'));
        $local = $row === null ? null : LocalFeed::configured($this->basePath)->find((string) $row['version']);

        return $local !== null && is_file($local->archivePath) ? null : $row;
    }

    /**
     * Blocking issues first. Read from the archive before it is verified: the start verifies it again.
     *
     * @return list<PreflightIssue>
     */
    public function preflight(FeedRelease $release, bool $skipDump = false): array
    {
        try {
            $manifest = ReleaseManifest::fromJson((string) @file_get_contents(
                'zip://' . $release->archivePath . '#' . ReleaseManifest::FILE,
            ));
            $issues = $this->appSteps()->preflight(
                $manifest,
                $release->archivePath,
                fromCli: false,
                skipDump: $skipDump,
            );
        } catch (InvalidReleaseManifestException) {
            return [new PreflightIssue('release_unreadable', IssueSeverity::Blocking)];
        } catch (Throwable $e) {
            logs()->warning('Engine update preflight failed: ' . $e->getMessage());

            return [new PreflightIssue('preflight_failed', IssueSeverity::Blocking, ['message' => $e->getMessage()])];
        }

        return self::blockingFirst($issues);
    }

    /**
     * The preflight the page shows. It renames probe dirs and forecasts the dump, so it runs on a full page load
     * and the fragments and polls of that page reuse it until the release changes or the admin asks again.
     *
     * @return list<PreflightIssue>
     */
    public function shownPreflight(FeedRelease $release, bool $fresh): array
    {
        $kept = session()->get(self::CHECKS);
        if (!$fresh && is_array($kept) && ( $kept['key'] ?? null ) === self::checksKey($release)) {
            return array_values(array_map(PreflightIssue::fromArray(...), (array) ( $kept['issues'] ?? [] )));
        }

        $issues = $this->preflight($release);
        $this->keepChecks($release, $issues);

        return $issues;
    }

    /** @param list<PreflightIssue> $issues */
    public function keepChecks(FeedRelease $release, array $issues): void
    {
        session()->set(self::CHECKS, [
            'key' => self::checksKey($release),
            'issues' => array_map(static fn(PreflightIssue $issue): array => $issue->toArray(), $issues),
        ]);
    }

    public function forgetChecks(): void
    {
        session()->remove(self::CHECKS);
    }

    private static function checksKey(FeedRelease $release): string
    {
        return (
            $release->version
            . '|'
            . (int) @filesize($release->archivePath)
            . '|'
            . (int) @filemtime($release->archivePath)
        );
    }

    /**
     * Empty also when the version is no longer kept: the restore itself says so.
     *
     * @return list<PreflightIssue>
     */
    public function restorePreflight(string $version): array
    {
        $id = $this->starter()->restoreId($version);

        return (
            $id === null ? [] : self::blockingFirst($this->appSteps()->restorePreflight($version, $id, fromCli: false))
        );
    }

    private function appSteps(): AppSteps
    {
        return new AppSteps($this->basePath, App::getInstance(), new SignedRelease(new ReleaseKeys()));
    }

    /**
     * @param list<PreflightIssue> $issues
     * @return list<PreflightIssue>
     */
    private static function blockingFirst(array $issues): array
    {
        usort(
            $issues,
            static fn(PreflightIssue $a, PreflightIssue $b): int => (
                (int) ( $b->severity === IssueSeverity::Blocking ) - (int) ( $a->severity === IssueSeverity::Blocking )
            ),
        );

        return $issues;
    }

    /** @return array{code: string, blocking: bool, text: string} */
    public static function describe(PreflightIssue $issue): array
    {
        $p = $issue->params;
        $mb = static fn(mixed $bytes): string => number_format((int) $bytes / 1048576, 0, ',', ' ');
        $replace = match ($issue->code) {
            'disk_space' => ['need' => $mb($p['need'] ?? 0), 'free' => $mb($p['free'] ?? 0)],
            'dump_too_long' => [
                'minutes' => (int) ceil((int) ( $p['seconds'] ?? 0 ) / 60),
                'size' => $mb($p['bytes'] ?? 0),
            ],
            'module_packages' => ['list' => implode('; ', array_map(
                static fn(string $module, array $packages): string => $module . ' (' . implode(', ', $packages) . ')',
                array_keys((array) ( $p['modules'] ?? [] )),
                array_values((array) ( $p['modules'] ?? [] )),
            ))],
            'local_changes' => ['count' => count((array) ( $p['files'] ?? [] ))],
            default => array_filter($p, is_scalar(...)),
        };
        if (isset($replace['path'])) {
            $replace['path'] = '/' . ltrim((string) $replace['path'], '/');
        }

        return [
            'code' => $issue->code,
            'blocking' => $issue->severity === IssueSeverity::Blocking,
            'text' => __('admin-update.preflight.' . $issue->code, $replace),
        ];
    }

    /** @return array<string, mixed>|null */
    public function journal(): ?array
    {
        return $this->starter()->current();
    }

    /**
     * The journal the hero shows: one in progress, or a finished one the admin has not dismissed yet.
     *
     * @return array<string, mixed>|null
     */
    public function shown(): ?array
    {
        $journal = $this->journal();
        $phase = $journal['phase'] ?? null;
        if ($journal === null || $phase === null || $phase === 'unknown') {
            return null;
        }

        $finished = in_array($phase, ['done', 'failed'], true);

        return $finished && !empty($journal['dismissed']) ? null : $journal;
    }

    /** An engine update that has not ended: modules and themes wait for it. */
    public function busy(): bool
    {
        $phase = $this->journal()['phase'] ?? null;

        return $phase !== null && !in_array($phase, ['done', 'failed'], true);
    }

    public function dismiss(): void
    {
        $journal = $this->journal();
        if ($journal !== null && in_array($journal['phase'] ?? null, ['done', 'failed'], true)) {
            FluteUpdateRunner::write($this->basePath, ['dismissed' => true] + $journal);
        }
    }

    public function remember(string $token): void
    {
        session()->set(self::TOKEN, $token);
    }

    public function token(): string
    {
        return (string) session()->get(self::TOKEN, '');
    }
}
