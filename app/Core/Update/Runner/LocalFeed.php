<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;
use Throwable;

/**
 * Releases listed in a JSON file next to their archives:
 * `{"releases": [{"version", "channel", "archive", "sidecar"}]}`, paths relative to the feed file.
 * An entry that cannot be read is left out; the signature is checked later, when the release is staged.
 */
final class LocalFeed
{
    public const FILE = 'storage/app/update/feed.json';

    public function __construct(
        private readonly string $feedFile,
    ) {
    }

    /** The feed the engine installs from: `app.update_feed_file` unless the caller names another file. */
    public static function configured(string $basePath, ?string $file = null): self
    {
        $file = (string) ( $file ?: config('app.update_feed_file') ?: self::FILE );

        return new self(str_starts_with($file, '/') ? $file : rtrim($basePath, '/') . '/' . $file);
    }

    /** The update channel setting `early` takes beta releases too. */
    public function latestFor(string $updateChannel, string $installed): ?FeedRelease
    {
        return $this->latest($updateChannel === 'stable' ? 'stable' : 'beta', $installed);
    }

    public function latest(string $channel, string $installed): ?FeedRelease
    {
        $allowed = $channel === 'beta' ? ['stable', 'beta'] : ['stable'];
        $latest = null;
        foreach ($this->releases() as $release) {
            if (
                in_array($release->channel, $allowed, true)
                && Comparator::greaterThan($release->version, $installed)
                && ( $latest === null || Comparator::greaterThan($release->version, $latest->version) )
            ) {
                $latest = $release;
            }
        }

        return $latest;
    }

    public function find(string $version): ?FeedRelease
    {
        foreach ($this->releases() as $release) {
            if ($release->version === $version) {
                return $release;
            }
        }

        return null;
    }

    /** @return list<FeedRelease> */
    private function releases(): array
    {
        $feed = json_decode((string) @file_get_contents($this->feedFile), true);
        $releases = [];
        foreach ((array) ( $feed['releases'] ?? [] ) as $entry) {
            $release = is_array($entry) ? $this->release($entry) : null;
            if ($release !== null) {
                $releases[] = $release;
            }
        }

        return $releases;
    }

    /** @param array<mixed> $entry */
    private function release(array $entry): ?FeedRelease
    {
        foreach (['version', 'channel', 'archive', 'sidecar'] as $field) {
            if (!is_string($entry[$field] ?? null) || $entry[$field] === '') {
                return null;
            }
        }

        try {
            ( new VersionParser() )->normalize($entry['version']);
        } catch (Throwable) {
            return null;
        }

        $sidecar = json_decode((string) @file_get_contents($this->resolve($entry['sidecar'])), true);

        return is_array($sidecar)
            ? new FeedRelease($entry['version'], $entry['channel'], $this->resolve($entry['archive']), $sidecar)
            : null;
    }

    private function resolve(string $path): string
    {
        return str_starts_with($path, '/') ? $path : dirname($this->feedFile) . '/' . $path;
    }
}
