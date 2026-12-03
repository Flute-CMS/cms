<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * A binding is text: `servers game=730 limit=6` (the key, then declared `name=value` params).
 * Rows are cached briefly per source + params, so a page's re-renders share one fetch;
 * a missing, failing or empty source yields [] and the block falls back to its static items.
 */
final class ComponentSources
{
    public const MAX_ROWS = 12;

    private const TTL = 45;

    private const ERROR_TTL = 10;

    private const MAX_VALUE = 300;

    private const SAMPLE_VALUE = 80;

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @return array<string, ComponentSource> */
    public function all(): array
    {
        $out = [];

        try {
            foreach ($this->registry->providersAs(
                SurfaceKeys::STUDIO_COMPONENT_SOURCE,
                ComponentSource::class,
            ) as $source) {
                $out[$source->key()] ??= $source;
            }
        } catch (\Throwable $e) {
            self::warn('resolve', $e);
        }

        return $out;
    }

    /** @return list<string> one line per source for Flute AI (studio_site) */
    public function brief(): array
    {
        $out = [];

        foreach ($this->all() as $key => $source) {
            $params = [];

            foreach ($source->params() + ['limit' => '1-' . self::MAX_ROWS] as $name => $meaning) {
                $params[] = $name . ': ' . $meaning;
            }

            $out[] =
                $key
                . ' — '
                . $source->description()
                . ' · row fields: '
                . implode(', ', $source->fields())
                . ' · params: '
                . implode('; ', $params);
        }

        return $out;
    }

    /**
     * Up to `$n` real rows per source (default params, strings cut to 80 chars) — what the fields hold
     * on this site right now; [] for a source with no rows.
     *
     * @return array<string, list<array<string, scalar>>>
     */
    public function samples(int $n = 2): array
    {
        $out = [];

        foreach (array_keys($this->all()) as $key) {
            $out[$key] = array_map(
                static fn(array $row): array => array_map(static fn(mixed $v): mixed => is_string($v)
                    && mb_strlen($v) > self::SAMPLE_VALUE
                        ? mb_substr($v, 0, self::SAMPLE_VALUE) . '…'
                        : $v, $row),
                $this->rows($key, [], $n),
            );
        }

        return $out;
    }

    public function get(string $key): ?ComponentSource
    {
        return $this->all()[$key] ?? null;
    }

    /** @return list<array<string, scalar>> rows of a textual binding, [] when unset/unknown/failing */
    public function bound(string $binding): array
    {
        $tokens = preg_split('/\s+/', trim($binding), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $key = (string) array_shift($tokens);
        $params = [];

        foreach ($tokens as $token) {
            [$name, $value] = array_pad(explode('=', $token, 2), 2, '');
            $params[strtolower($name)] = $value;
        }

        $limit = (int) ( $params['limit'] ?? self::MAX_ROWS );
        unset($params['limit']);

        return $key === '' ? [] : $this->rows($key, $params, $limit);
    }

    /**
     * @param array<string, string> $params
     * @return list<array<string, scalar>>
     */
    public function rows(string $key, array $params = [], int $limit = self::MAX_ROWS): array
    {
        $source = $this->get($key);

        if ($source === null) {
            return [];
        }

        // Before the cache: rows a visitor's request fetched are as foreign to an AI run that reads them.
        if ($source instanceof JsonSource) {
            \Flute\Core\Ai\OutsideContent::read();
        }

        $params = array_intersect_key(array_map(static fn(mixed $v): string => mb_substr(
            is_scalar($v) ? (string) $v : '',
            0,
            self::MAX_VALUE,
        ), $params), $source->params());
        ksort($params);
        $limit = max(1, min(self::MAX_ROWS, $limit));
        $cacheKey =
            'studio.component_source.' . $key . '.' . md5((string) json_encode([$params, $limit, self::locale()]));
        $cached = self::cacheGet($cacheKey);

        if (is_array($cached)) {
            /** @var list<array<string, scalar>> $cached */
            return $cached;
        }

        try {
            $rows = self::clean($source->rows($params, $limit), $limit);
        } catch (\Throwable $e) {
            self::warn($key, $e);
            $rows = [];
        }

        self::cacheSet($cacheKey, $rows, $rows === [] ? self::ERROR_TTL : self::TTL);

        return $rows;
    }

    /** @return list<array<string, scalar>> scalar values only, strings capped, at most $limit rows */
    private static function clean(mixed $rows, int $limit): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — a module's rows are untrusted until checked here
        foreach (is_array($rows) ? array_slice($rows, 0, $limit) : [] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $clean = [];

            // @mago-expect analysis:mixed-assignment — same
            foreach ($row as $name => $value) {
                if (is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/', $name) === 1 && is_scalar($value)) {
                    $clean[$name] = is_string($value) ? mb_substr($value, 0, self::MAX_VALUE) : $value;
                }
            }

            $out[] = $clean;
        }

        return $out;
    }

    /** Rows may hold translated text (menu titles, social names), so they are cached per language. */
    private static function locale(): string
    {
        try {
            return function_exists('app') ? (string) app()->getLang() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private static function cacheGet(string $key): mixed
    {
        try {
            return function_exists('cache') ? cache()->get($key) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param list<array<string, scalar>> $rows */
    private static function cacheSet(string $key, array $rows, int $ttl): void
    {
        try {
            if (function_exists('cache')) {
                cache()->set($key, $rows, $ttl);
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no cache = a fetch per render; the page still renders
        }
    }

    private static function warn(string $key, \Throwable $e): void
    {
        try {
            if (function_exists('logs')) {
                logs('sections')->warning('studio.component_source.failed', [
                    'source' => $key,
                    'error' => $e->getMessage(),
                ]);
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a broken logger must not break the page either
        }
    }
}
