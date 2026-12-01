<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Closure;
use Flute\Core\Template\CachingViewFinder;

/**
 * A value worked out from files. A web request outside debug takes it as it was; the files are compared with the disk
 * after the response, at most once in TRUST_SECONDS, so an edit shows on the request after that one.
 */
final class DiskStamp
{
    private const VALUES = 'disk_stamp.values';

    private const FILES = 'disk_stamp.files.';

    private const TRUST_SECONDS = 30;

    private const TTL = 86400;

    private const MAX_VALUES = 500;

    /** @var array<string, array{value: mixed, checked: int}>|null */
    private static ?array $values = null;

    /** @var array<string, array{value: mixed, checked: int}|null> written after the response; null removes */
    private static array $stored = [];

    /** @var array<string, array<string, int>> */
    private static array $stamps = [];

    /** @var array<string, Closure> */
    private static array $unverified = [];

    private static int $epoch = 0;

    private static mixed $request = null;

    /**
     * @template T
     * @param Closure(): array{0: T, 1: list<string>} $build the value and the files it follows
     * @param null|Closure(T): bool $usable whether a kept value may still be served
     * @return T
     */
    public static function remember(string $key, Closure $build, ?Closure $usable = null): mixed
    {
        if (!self::applies()) {
            return $build()[0];
        }

        $values = self::values();
        $key .= '.' . self::$epoch;
        $entry = $values[$key] ?? null;

        if ($entry === null || $usable !== null && !$usable($entry['value'])) {
            return self::store($key, $build);
        }

        if ($entry['checked'] <= ( time() - self::TRUST_SECONDS )) {
            self::$unverified[$key] = $build;
            self::settleLater();
        }

        return $entry['value'];
    }

    public static function forget(string $key): void
    {
        if (self::applies()) {
            self::values();
            $key .= '.' . self::$epoch;
            self::$stored[$key] = null;
            unset(self::$values[$key]);
            self::settle();
        }
    }

    public static function applies(): bool
    {
        return PHP_SAPI !== 'cli' && is_installed() && !is_debug() && !is_development();
    }

    private static function store(string $key, Closure $build): mixed
    {
        [$value, $files] = $build();
        self::$values[$key] = self::$stored[$key] = ['value' => $value, 'checked' => time()];
        self::$stamps[$key] = self::stamp($files);
        self::settleLater();

        return $value;
    }

    private static function settleLater(): void
    {
        SWRQueue::queue('disk_stamp', self::settle(...));
    }

    /** One write after the response, however many values the page has. */
    private static function settle(): void
    {
        foreach (self::$unverified as $key => $build) {
            $stamp = cache()->get(self::FILES . $key);

            if (!is_array($stamp) || $stamp !== self::stamp(array_keys($stamp))) {
                self::store($key, $build);
            } elseif (isset(self::$values[$key])) {
                self::$stored[$key] = ['value' => self::$values[$key]['value'], 'checked' => time()];
            }
        }

        foreach (self::$stamps as $key => $stamp) {
            cache()->set(self::FILES . $key, $stamp, self::TTL);
        }

        // Merged into what other requests wrote meanwhile.
        $kept = array_filter([...( (array) cache()->get(self::VALUES, []) ), ...self::$stored]);
        cache()->set(self::VALUES, array_slice($kept, -self::MAX_VALUES, null, true), self::TTL);
        self::$unverified = self::$stamps = self::$stored = [];
    }

    /**
     * @param list<string> $files
     * @return array<string, int>
     */
    private static function stamp(array $files): array
    {
        $stamp = [];
        foreach ($files as $file) {
            $stamp[$file] = (int) @filemtime($file);
        }

        return $stamp;
    }

    /** @return array<string, array{value: mixed, checked: int}> */
    private static function values(): array
    {
        $request = $_SERVER['FLUTE_REQUEST_START'] ?? null;
        if (self::$values === null || self::$request !== $request) {
            self::$request = $request;
            self::$values = (array) cache()->get(self::VALUES, []);
            self::$epoch = CachingViewFinder::epoch();
        }

        return self::$values;
    }
}
