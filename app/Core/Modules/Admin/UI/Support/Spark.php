<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Cycle\Database\Injection\Fragment;

/**
 * Daily-count series for stats-strip sparklines: buckets rows of an
 * ActiveRecord entity by a date column over the last N days (app timezone),
 * fetching only the raw column so large tables stay cheap.
 */
final class Spark
{
    /**
     * @param class-string $entity
     * @param callable|null $where receives the ActiveQuery before execution
     * @return list<float>
     */
    public static function daily(
        string $entity,
        string $property,
        string $dbColumn,
        int $days = 14,
        ?callable $where = null,
    ): array {
        $days = max(2, $days);
        $appTz = new \DateTimeZone(config('app.timezone', 'UTC'));
        $dbTz = new \DateTimeZone('UTC');

        $today = ( new \DateTimeImmutable('now', $appTz) )->setTime(0, 0);
        $from = $today->modify('-' . ( $days - 1 ) . ' days');

        $buckets = [];
        for ($i = 0; $i < $days; $i++) {
            $buckets[$from->modify('+' . $i . ' days')->format('Y-m-d')] = 0.0;
        }

        try {
            $query = $entity::query()->where($property, '>=', $from->setTimezone($dbTz));
            if ($where !== null) {
                $query = $where($query) ?? $query;
            }
            $select = $query->buildQuery();
            $select->columns([new Fragment($dbColumn . ' as bucket_at')]);

            foreach ($select->fetchAll() as $row) {
                $raw = $row['bucket_at'] ?? null;
                if ($raw === null) {
                    continue;
                }
                $when = $raw instanceof \DateTimeInterface
                    ? \DateTimeImmutable::createFromInterface($raw)
                    : new \DateTimeImmutable((string) $raw, $dbTz);
                $day = $when->setTimezone($appTz)->format('Y-m-d');
                if (array_key_exists($day, $buckets)) {
                    $buckets[$day]++;
                }
            }
        } catch (\Throwable $e) {
            logs()->warning('admin.spark.rows_failed', ['entity' => $entity, 'error' => $e->getMessage()]);

            return [];
        }

        return array_values($buckets);
    }

    /**
     * @return list<string> d.m labels aligned with daily() buckets
     */
    public static function labels(int $days = 14): array
    {
        $days = max(2, $days);
        $appTz = new \DateTimeZone(config('app.timezone', 'UTC'));
        $today = ( new \DateTimeImmutable('now', $appTz) )->setTime(0, 0);
        $from = $today->modify('-' . ( $days - 1 ) . ' days');

        $labels = [];
        for ($i = 0; $i < $days; $i++) {
            $labels[] = $from->modify('+' . $i . ' days')->format('d.m');
        }

        return $labels;
    }
}
