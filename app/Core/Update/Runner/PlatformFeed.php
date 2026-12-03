<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Closure;
use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;
use Flute\Core\App;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Package\SignedRelease;
use FluteUpdateRunner;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Engine releases of the platform. The archive comes in parts, so a shared host with a short time limit or a dropped
 * connection goes on from where it stopped; a verified one is put into the local feed the update installs from.
 */
final class PlatformFeed
{
    private const ROOT = 'storage/app/update/';

    private const DIRECTORY = self::ROOT . 'download';

    private const PART = 2 * 1024 * 1024;

    private const FRESH = 300;

    public const CRON_AGE = 6 * 3600;

    private const OFFER = self::ROOT . 'platform-offer.json';

    public function __construct(
        private readonly string $basePath,
        private readonly PlatformClient $client,
        private readonly SignedRelease $signed,
        private readonly Closure $token,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled = true,
        private readonly string $installed = App::VERSION,
    ) {
    }

    /**
     * Asks the platform when the last answer is old; a failed question leaves that answer in place.
     *
     * @return array<string, mixed>|null the release the site should go to next
     */
    public function refresh(string $updateChannel, int $maxAge = self::FRESH): ?array
    {
        $kept = $this->kept($updateChannel);
        if (!$this->enabled || $kept !== null && ( time() - $kept['at'] ) < $maxAge) {
            return $this->known($updateChannel);
        }

        $row = $kept['release'] ?? null;
        try {
            $feed = $this->client->coreReleases(
                $updateChannel === 'stable' ? 'stable' : 'beta',
                $this->installed,
                ( $this->token )(),
            );
            $row = $this->next((array) ( $feed['releases'] ?? [] ));
            $this->keep($updateChannel, $row, time());
            $this->prune($row);
        } catch (Throwable $e) {
            $this->logger->warning('Engine releases were not read: ' . $e->getMessage());
            $this->keep($updateChannel, $row, time() - max(0, $maxAge - self::FRESH));
        }

        return $this->known($updateChannel);
    }

    /**
     * What the platform answered last, without asking it.
     *
     * @return array<string, mixed>|null
     */
    public function known(string $updateChannel): ?array
    {
        $row = $this->kept($updateChannel)['release'] ?? null;

        return $this->enabled && $row !== null && Comparator::greaterThan($row['version'], $this->installed)
            ? $row
            : null;
    }

    /** @param array<string, mixed> $row */
    public function started(array $row): bool
    {
        return is_file($this->part($row));
    }

    /** @param array<string, mixed> $row */
    public function received(array $row): int
    {
        clearstatcache(true, $this->part($row));

        return (int) @filesize($this->part($row));
    }

    /** @param array<string, mixed> $row */
    public function start(array $row): void
    {
        $this->directory(self::DIRECTORY);
        if (!@touch($this->part($row))) {
            throw new RuntimeException('Cannot write to ' . self::DIRECTORY);
        }
    }

    /** @param array<string, mixed> $row */
    public function cancel(array $row): void
    {
        @unlink($this->part($row));
    }

    /**
     * Downloads parts until the time is up. Another process downloading the same release makes this one step aside.
     *
     * @param array<string, mixed> $row
     * @throws RuntimeException
     * @return bool whether the release is complete and listed in the local feed
     */
    public function advance(array $row, float $seconds): bool
    {
        $this->start($row);
        $part = $this->part($row);
        $out = @fopen($part, 'c+b');
        if ($out === false) {
            throw new RuntimeException('Cannot write to ' . self::DIRECTORY);
        }

        try {
            if (!flock($out, LOCK_EX | LOCK_NB)) {
                return false;
            }
            $size = (int) $row['sidecar']['size'];
            $deadline = microtime(true) + $seconds;
            for ($offset = $this->tail($out, $size); $offset < $size; $offset = $this->tail($out, $size)) {
                if ($offset > 0 && microtime(true) >= $deadline) {
                    return false;
                }
                $this->append($out, $row, $offset, min(self::PART, $size - $offset));
            }
            $this->list($row, $part);

            return true;
        } finally {
            fclose($out);
        }
    }

    /**
     * @param array<array-key, mixed> $releases newest first
     * @return array<string, mixed>|null
     */
    private function next(array $releases): ?array
    {
        foreach ($releases as $row) {
            if (!is_array($row) || ( $row['yanked'] ?? false ) === true || !$this->isReadable($row)) {
                continue;
            }
            $minFrom = $row['min_from'] ?? null;
            if (is_string($minFrom) && $minFrom !== '' && Comparator::lessThan($this->installed, $minFrom)) {
                continue;
            }

            return array_intersect_key($row, array_flip([
                'version',
                'channel',
                'released_at',
                'severity',
                'changelog_md',
                'download_url',
                'sidecar',
            ]));
        }

        return null;
    }

    /** @param array<array-key, mixed> $row */
    private function isReadable(array $row): bool
    {
        $sidecar = $row['sidecar'] ?? null;
        if (
            !is_string($row['version'] ?? null)
            || !is_string($row['channel'] ?? null)
            || !is_string($row['download_url'] ?? null)
            || !is_array($sidecar)
            || !is_int($sidecar['size'] ?? null)
            || $sidecar['size'] < 1
            || preg_match('/^[0-9a-f]{64}$/D', (string) ( $sidecar['sha256'] ?? '' )) !== 1
        ) {
            return false;
        }

        try {
            ( new VersionParser() )->normalize($row['version']);
        } catch (Throwable) {
            return false;
        }

        return Comparator::greaterThan($row['version'], $this->installed);
    }

    /**
     * @param resource $out
     * @param array<string, mixed> $row
     */
    private function append($out, array $row, int $offset, int $length): void
    {
        $bytes = $this->client->downloadPart((string) $row['download_url'], $offset, $length);
        if (fwrite($out, $bytes) !== strlen($bytes) || !fflush($out)) {
            throw new RuntimeException('The disk may be full.');
        }
        if (strlen($bytes) !== $length) {
            throw new RuntimeException('The connection broke off.');
        }
    }

    /**
     * Where the next part goes. A file longer than the release is of another one under the same name.
     *
     * @param resource $out
     */
    private function tail($out, int $size): int
    {
        fseek($out, 0, SEEK_END);
        $offset = (int) ftell($out);
        if ($offset > $size) {
            ftruncate($out, 0);
            fseek($out, 0);

            return 0;
        }

        return $offset;
    }

    /** @param array<string, mixed> $row */
    private function list(array $row, string $part): void
    {
        try {
            $this->signed->verify($part, $row['sidecar']);
        } catch (ReleaseVerificationException $e) {
            @unlink($part);

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        $name = 'flute-' . $row['sidecar']['sha256'] . '.zip';
        if (!@rename($part, $this->path(self::DIRECTORY . '/' . $name))) {
            throw new RuntimeException('Cannot write to ' . self::DIRECTORY);
        }
        $this->write(self::DIRECTORY . '/' . $name . '.sig.json', $row['sidecar']);
        $this->write(LocalFeed::FILE, [
            'releases' => [[
                'version' => $row['version'],
                'channel' => $row['channel'],
                'archive' => 'download/' . $name,
                'sidecar' => 'download/' . $name . '.sig.json',
            ]],
        ]);
        $this->prune($row);
    }

    private function directory(string $relative): void
    {
        $directory = $this->path($relative);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create ' . $relative);
        }
    }

    /** @param array<string, mixed> $data */
    private function write(string $relative, array $data): void
    {
        $this->directory(self::ROOT);
        $target = $this->path($relative);
        $temp = $target . '.' . bin2hex(random_bytes(4));
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $target)) {
            @unlink($temp);

            throw new RuntimeException('Cannot write ' . $relative);
        }
    }

    /**
     * Archives of other releases than the one the site goes to next; an update in progress reads its own copy or
     * this archive, so nothing is removed until it ends.
     *
     * @param array<string, mixed>|null $row
     */
    private function prune(?array $row): void
    {
        require_once \dirname(__DIR__, 4) . '/bootstrap/update-runner.php';
        $phase = FluteUpdateRunner::read($this->basePath)['phase'] ?? null;
        if ($phase !== null && !in_array($phase, FluteUpdateRunner::TERMINAL, true)) {
            return;
        }
        $keep = $row === null ? null : 'flute-' . (string) ( $row['sidecar']['sha256'] ?? '' ) . '.zip';
        foreach (glob($this->path(self::DIRECTORY) . '/flute-*.zip*') ?: [] as $file) {
            if ($keep === null || !str_starts_with(basename($file), $keep)) {
                @unlink($file);
            }
        }
        $listed = json_decode((string) @file_get_contents($this->path(LocalFeed::FILE)), true)['releases'] ?? [];
        $archive = (string) ( $listed[0]['archive'] ?? '' );
        if (str_starts_with($archive, 'download/') && !is_file($this->path(self::ROOT . $archive))) {
            $this->write(LocalFeed::FILE, ['releases' => []]);
        }
    }

    /** @return array{at: int, release: array<string, mixed>|null}|null */
    private function kept(string $updateChannel): ?array
    {
        $kept = json_decode((string) @file_get_contents($this->path(self::OFFER)), true);
        if (!is_array($kept) || !is_int($kept['at'] ?? null) || ( $kept['channel'] ?? null ) !== $updateChannel) {
            return null;
        }
        $release = $kept['release'] ?? null;

        return ['at' => $kept['at'], 'release' => is_array($release) ? $release : null];
    }

    /**
     * Beside the local feed and not in the cache: every module update clears the cache.
     *
     * @param array<string, mixed>|null $row
     */
    private function keep(string $updateChannel, ?array $row, int $at): void
    {
        try {
            $this->write(self::OFFER, ['at' => $at, 'channel' => $updateChannel, 'release' => $row]);
        } catch (RuntimeException $e) {
            $this->logger->warning($e->getMessage());
        }
    }

    /** @param array<string, mixed> $row */
    private function part(array $row): string
    {
        return $this->path(self::DIRECTORY . '/' . $row['sidecar']['sha256'] . '.part');
    }

    private function path(string $relative): string
    {
        return rtrim($this->basePath, '/') . '/' . $relative;
    }
}
