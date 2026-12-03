<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Closure;
use Composer\Semver\Semver;
use Flute\Core\App;
use Flute\Core\Update\Exceptions\RestoreUnavailableException;
use Flute\Core\Update\Exceptions\UpdateInProgressException;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Updaters\CmsPackageRecord;
use FluteUpdateRunner;
use FluteUpdateSwitch;

/** Writes the journal that starts an engine update or a restore; the runner drives it from there. */
final class UpdateStarter
{
    /** A prepare or backup journal untouched for this long was left by a closed tab or a killed command. */
    private const ABANDONED = 3600;

    private const RUNNER_FILES = ['update-runner.php', 'update-switch.php'];

    public function __construct(
        private readonly string $basePath,
        private readonly string $installed = App::VERSION,
    ) {
        require_once self::bootstrap() . '/update-switch.php';
    }

    /**
     * @throws UpdateInProgressException
     * @return array{journal: array<string, mixed>, token: string}
     */
    public function start(FeedRelease $release, bool $fromCli, bool $skipDump = false, ?int $actorId = null): array
    {
        return $this->locked(function () use ($release, $fromCli, $skipDump, $actorId): array {
            $this->refuseRunning();
            $this->adoptShippedManifest();
            $token = bin2hex(random_bytes(32));
            $journal = [
                ...$this->journal('update', $release->version, $token, $fromCli, $actorId),
                'phase' => 'prepare',
                'step' => 'check',
                'skip_dump' => $skipDump,
                'source' => ['archive' => $release->archivePath, 'sidecar' => $release->sidecar],
            ];
            FluteUpdateRunner::write($this->basePath, $journal);

            return ['journal' => $this->current() ?? $journal, 'token' => $token];
        });
    }

    /**
     * Restores a version an earlier update parked: no download and no migrations, the code goes back as it was.
     *
     * @throws UpdateInProgressException
     * @throws RestoreUnavailableException
     * @return array{journal: array<string, mixed>, token: string}
     */
    public function restore(string $version, bool $fromCli, ?int $actorId = null): array
    {
        return $this->locked(function () use ($version, $fromCli, $actorId): array {
            $this->refuseRunning();
            $source = $this->restoreSources()[$version] ?? throw new RestoreUnavailableException($version);
            $token = bin2hex(random_bytes(32));
            $journal = [
                ...$this->journal('restore', $version, $token, $fromCli, $actorId),
                'phase' => 'switch',
                'step' => 'drain',
                'restore_id' => $source,
                'maintenance_since' => time(),
            ];
            $journal['paths']['runner'] = $this->copyRunner((string) $journal['id']);
            FluteUpdateRunner::write($this->basePath, $journal);

            return ['journal' => $this->current() ?? $journal, 'token' => $token];
        });
    }

    /**
     * Stops an update that has not touched the site yet.
     *
     * @throws UpdateInProgressException
     */
    public function cancel(): void
    {
        $this->locked(function (): void {
            $journal = $this->current();
            if ($journal === null || FluteUpdateRunner::holds($journal) || !$this->isPreparing($journal)) {
                throw new UpdateInProgressException((string) ( $journal['phase'] ?? 'none' ));
            }
            FluteUpdateRunner::write($this->basePath, $this->cancelled($journal));
        });
    }

    /**
     * Versions a restore can bring back, newest first.
     *
     * @return list<string>
     */
    public function available(): array
    {
        return Semver::rsort(array_keys($this->restoreSources()));
    }

    /** Id of the update that parked this version, which a restore brings back from. */
    public function restoreId(string $version): ?string
    {
        return $this->restoreSources()[$version] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function current(): ?array
    {
        return FluteUpdateRunner::read($this->basePath);
    }

    /**
     * Version => id of the newest update that left it parked, for versions whose dirs and manifest are all still here.
     *
     * @return array<string, string>
     */
    private function restoreSources(): array
    {
        $history = json_decode((string) @file_get_contents($this->path(UpdateFinisher::HISTORY)), true);
        $sources = [];
        foreach (array_reverse(is_array($history) ? $history : []) as $entry) {
            $version = (string) ( $entry['from'] ?? '' );
            $id = (string) ( $entry['id'] ?? '' );
            if ($version === '' || $version === $this->installed || isset($sources[$version])) {
                continue;
            }

            $manifest = FluteUpdateSwitch::manifest($this->path(
                FluteUpdateSwitch::RELEASES . '/' . basename($version) . '.json',
            ));
            $dirs = [...( $manifest['owned']['dirs'] ?? [] ), ...( $manifest['owned']['data'] ?? [] )];
            $base = FluteUpdateRunner::base($this->basePath);
            $parked = array_filter($dirs, static fn(string $dir): bool => is_dir(FluteUpdateSwitch::parkedPath(
                $base,
                $dir,
                $version,
                $id,
            )));
            if ($dirs !== [] && count($parked) === count($dirs)) {
                $sources[$version] = $id;
            }
        }

        return $sources;
    }

    /**
     * A site unpacked from a release archive has only the root manifest; without it as the installed release the
     * update would neither remove files the new version dropped nor keep the old manifest a restore reads.
     */
    private function adoptShippedManifest(): void
    {
        $installed = $this->path(CmsPackageRecord::INSTALLED);
        $shipped = $this->path(ReleaseManifest::FILE);
        if (is_file($installed) || ( FluteUpdateSwitch::manifest($shipped)['version'] ?? null ) !== $this->installed) {
            return;
        }
        if (!@copy($shipped, $installed)) {
            throw new \RuntimeException('Cannot write ' . CmsPackageRecord::INSTALLED);
        }
    }

    /** @throws UpdateInProgressException */
    private function refuseRunning(): void
    {
        $journal = $this->current();
        if ($journal === null || in_array($journal['phase'] ?? null, FluteUpdateRunner::TERMINAL, true)) {
            return;
        }

        if ($this->isPreparing($journal) && ( time() - (int) ( $journal['heartbeat_at'] ?? 0 ) ) > self::ABANDONED) {
            FluteUpdateRunner::write($this->basePath, $this->cancelled($journal));

            return;
        }

        throw new UpdateInProgressException((string) ( $journal['phase'] ?? 'unknown' ));
    }

    /**
     * @param array<string, mixed> $journal
     * @return array<string, mixed>
     */
    private function cancelled(array $journal): array
    {
        foreach (['stage', 'runner'] as $key) {
            $this->remove($journal['paths'][$key] ?? null);
        }
        $archive = $journal['paths']['archive'] ?? null;
        $this->remove(is_string($archive) && $archive !== '' ? dirname($archive) : null);

        $journal['phase'] = 'failed';
        $journal['holder'] = null;
        $journal['error'] = [
            'code' => 'cancelled',
            'message' => 'The update was cancelled before it touched the site.',
        ];

        return FluteUpdateRunner::log($journal, 'cancelled');
    }

    /** @param array<string, mixed> $journal */
    private function isPreparing(array $journal): bool
    {
        return in_array($journal['phase'] ?? null, ['prepare', 'backup'], true);
    }

    /** @return array<string, mixed> */
    private function journal(string $mode, string $to, string $token, bool $fromCli, ?int $actorId): array
    {
        return [
            'format' => FluteUpdateRunner::FORMAT,
            'id' => self::uuid(),
            'from' => $this->installed,
            'to' => $to,
            'mode' => $mode,
            'attempt' => 0,
            'started_at' => time(),
            'holder' => null,
            'token_sha256' => hash('sha256', $token),
            'from_cli' => $fromCli,
            'actor_id' => $actorId,
            'paths' => [],
            'migrations_applied' => [],
            'error' => null,
            'log' => [],
        ];
    }

    /** The live bootstrap/ is renamed by the restore, so the runner runs from a copy, as an update's does. */
    private function copyRunner(string $id): string
    {
        $relative = Stager::ROOT . 'runner-' . $id;
        $dir = $this->path($relative);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('runner_missing: cannot create ' . $relative);
        }
        foreach (self::RUNNER_FILES as $file) {
            if (!@copy(self::bootstrap() . '/' . $file, $dir . '/' . $file)) {
                throw new \RuntimeException('runner_missing: cannot copy ' . $file);
            }
        }

        return $relative;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function locked(Closure $work): mixed
    {
        if (!FluteUpdateRunner::acquire($this->basePath)) {
            throw new UpdateInProgressException((string) ( $this->current()['phase'] ?? 'unknown' ));
        }

        try {
            return $work();
        } finally {
            FluteUpdateRunner::release($this->basePath);
        }
    }

    private function remove(mixed $relative): void
    {
        if (is_string($relative) && $relative !== '' && !str_contains($relative, '..')) {
            FluteUpdateRunner::removeTree($this->path($relative));
        }
    }

    private static function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));

        return sprintf(
            '%s-%s-4%s-%x%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 13, 3),
            8 | ( hexdec($hex[16]) & 3 ),
            substr($hex, 17, 3),
            substr($hex, 20, 12),
        );
    }

    /** The bootstrap/ of the code running now, not the site's: a test site has none. */
    private static function bootstrap(): string
    {
        return \dirname(__DIR__, 4) . '/bootstrap';
    }

    private function path(string $relative): string
    {
        return rtrim($this->basePath, '/') . '/' . $relative;
    }
}
