<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Support\JsonText;
use Throwable;

/**
 * Where an uploaded file is referenced: a text column of any table (core and module alike, never named here) and literal config files.
 *
 * ponytail: full LIKE scan per table, capped at ROW_CAP rows each and cached
 * for TTL seconds; a fresh check of one file scans for that name without the cap.
 * Move to a reference table written by the fields if a site ever outgrows it.
 */
final class MediaUsage
{
    public const CACHE_KEY = 'media.usage.index';

    private const TTL = 300;

    private const ROW_CAP = 5000;

    /** Journals and caches keep old values; they must not pin a file forever. */
    private const SKIP = '/(log|audit|session|cache|notification|queue|job|token|history|journal|revision|migration|trash)/i';

    private const TEXT_TYPES = ['string', 'text', 'tinyText', 'mediumText', 'longText', 'json'];

    /** `assets/uploads/<name>` also JSON-escaped (`assets\/uploads\/`). */
    private const PATTERN = '~assets\\\\?/uploads\\\\?/([A-Za-z0-9._-]+\.[A-Za-z0-9]{2,5})~';

    /** @mago-ignore analysis:non-existent-class-like — Symfony and Cycle are outside the analyser's view */
    public function __construct(
        private readonly string $configDir,
        private readonly ?DatabaseInterface $db = null,
    ) {
    }

    /** @return list<string> places that reference the file, e.g. `users`, `config/app.php` */
    public function of(string $name, bool $fresh = false): array
    {
        return ( $fresh ? $this->build($name) : $this->index() )[$name] ?? [];
    }

    /**
     * @return array<string, list<string>>
     *
     * @mago-ignore analysis:mixed-method-access,mixed-assignment,less-specific-return-statement — the cache driver is untyped; only this class writes the key
     */
    public function index(bool $fresh = false): array
    {
        if ($fresh || !function_exists('cache')) {
            $index = $this->build();

            $this->store($index);

            return $index;
        }

        try {
            $cached = cache()->get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache down: fall through to a fresh scan
        }

        $index = $this->build();
        $this->store($index);

        return $index;
    }

    /** @mago-ignore analysis:mixed-method-access — the cache driver is untyped */
    public function forget(): void
    {
        try {
            if (function_exists('cache')) {
                cache()->delete(self::CACHE_KEY);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache down: the next read rebuilds anyway
        }
    }

    /** @return array<string, list<string>> */
    private function build(?string $only = null): array
    {
        $found = [];

        foreach (glob(rtrim($this->configDir, '/') . '/*.php') ?: [] as $file) {
            self::collect((string) @file_get_contents($file), 'config/' . basename($file), $found);
        }

        if ($this->db !== null) {
            $this->scanDatabase($this->db, $found, $only);
        }

        return array_map(static fn(array $places): array => array_keys($places), $found);
    }

    /**
     * @param array<string, array<string, true>> $found
     *
     * @mago-ignore analysis:non-existent-class-like,invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator,mixed-argument,invalid-type-cast — Symfony and Cycle are outside the analyser's view
     */
    private function scanDatabase(DatabaseInterface $db, array &$found, ?string $only = null): void
    {
        $needle = '%' . ( $only ?? 'uploads' ) . '%';

        try {
            $tables = $db->getTables();
        } catch (Throwable) {
            return;
        }

        foreach ($tables as $table) {
            $name = $table->getName();

            if (preg_match(self::SKIP, $name) === 1) {
                continue;
            }

            try {
                $columns = [];

                foreach ($table->getColumns() as $column) {
                    if (in_array($column->getAbstractType(), self::TEXT_TYPES, true)) {
                        $columns[] = $column->getAbstractType() === 'json'
                            ? JsonText::column($db, $column->getName())
                            : $column->getName();
                    }
                }

                if ($columns === []) {
                    continue;
                }

                $query = $db
                    ->select($columns)
                    ->from($name)
                    ->where(static function ($where) use ($columns, $needle): void {
                        foreach ($columns as $column) {
                            $where->orWhere($column, 'like', $needle);
                        }
                    });

                if ($only === null) {
                    $query->limit(self::ROW_CAP);
                }

                foreach ($query->fetchAll() as $row) {
                    foreach ((array) $row as $value) {
                        if (is_string($value)) {
                            self::collect($value, $name, $found);
                        }
                    }
                }
            } catch (Throwable) {
                continue;
            }
        }
    }

    /**
     * @param array<string, array<string, true>> $found
     *
     * @mago-ignore analysis:reference-to-undefined-variable,undefined-variable,mixed-array-access,invalid-iterator,mixed-assignment,mixed-array-index — preg_match_all fills $m
     */
    private static function collect(string $text, string $place, array &$found): void
    {
        if (!str_contains($text, 'uploads') || !preg_match_all(self::PATTERN, $text, $m)) {
            return;
        }

        foreach ($m[1] as $file) {
            $found[$file][$place] = true;
        }
    }

    /**
     * @param array<string, list<string>> $index
     *
     * @mago-ignore analysis:mixed-method-access — the cache driver is untyped
     */
    private function store(array $index): void
    {
        try {
            if (function_exists('cache')) {
                cache()->set(self::CACHE_KEY, $index, self::TTL);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache down: the index is only a speed-up
        }
    }
}
