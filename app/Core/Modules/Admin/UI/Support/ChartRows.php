<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Cycle\Database\Injection\Fragment;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Rows of an ActiveRecord entity inside a ChartPeriod for chart sources: totals() counts and sums them per bucket in
 * SQL; fetch() returns the raw rows (`['t' => unix time] + extra columns`) for a source that must reduce them itself.
 */
final class ChartRows
{
    /**
     * One entry per bucket of `$period->starts()`: `count` and, per `$sums` alias, the SUM as the database returns it
     * (null for an empty bucket). The bucket is a CASE over the bucket starts, so it matches ChartPeriod::indexOf()
     * in the app timezone, DST included, on every driver.
     *
     * @param class-string $entity
     * @param array<string, string> $sums alias => db column
     * @param callable|null $where receives the ActiveQuery, may return it
     * @return list<array{count: int, ...<string, int|string|null>}>
     */
    public static function totals(
        string $entity,
        string $property,
        string $dbColumn,
        ChartPeriod $period,
        array $sums = [],
        ?callable $where = null,
    ): array {
        $starts = $period->starts();
        $empty = ['count' => 0] + array_fill_keys(array_keys($sums), null);
        $out = array_fill(0, count($starts), $empty);
        if ($starts === []) {
            return [];
        }

        $utc = new DateTimeZone('UTC');
        $case = 'CASE';
        $bounds = [];
        foreach (array_slice($starts, 1) as $i => $start) {
            $case .= ' WHEN ' . $dbColumn . ' < ? THEN ' . $i;
            $bounds[] = ( new DateTimeImmutable('@' . $start) )->setTimezone($utc);
        }
        $case .= ' ELSE ' . ( count($starts) - 1 ) . ' END';

        try {
            $query = $entity::query()
                ->where($property, '>=', $period->from->setTimezone($utc))
                ->where($property, '<', $period->to->setTimezone($utc));
            if ($where !== null) {
                $query = $where($query) ?? $query;
            }
            $columns = [new Fragment($case . ' as chart_b', ...$bounds), new Fragment('COUNT(*) as chart_count')];
            foreach ($sums as $alias => $column) {
                $columns[] = new Fragment('SUM(' . $column . ') as chart_' . $alias);
            }
            $select = $query->buildQuery();
            $select->columns($columns);
            $select->groupBy('chart_b');
            $raw = $select->fetchAll();
        } catch (Throwable $e) {
            logs()->warning('admin.chart.rows_failed', ['entity' => $entity, 'error' => $e->getMessage()]);

            return $out;
        }

        foreach ($raw as $row) {
            $bucket = (int) ( $row['chart_b'] ?? -1 );
            if (!isset($out[$bucket])) {
                continue;
            }
            $out[$bucket]['count'] = (int) ( $row['chart_count'] ?? 0 );
            foreach (array_keys($sums) as $alias) {
                $value = $row['chart_' . $alias] ?? null;
                $out[$bucket][$alias] = is_int($value) || is_string($value)
                    ? $value
                    : ( is_float($value) ? (string) $value : null );
            }
        }

        return $out;
    }

    /**
     * @param class-string $entity
     * @param array<string, string> $extra alias => db column
     * @param callable|null $where receives the ActiveQuery, may return it
     * @return list<array<string, mixed>> each row has `t` (unix) plus the extra aliases
     */
    public static function fetch(
        string $entity,
        string $property,
        string $dbColumn,
        ChartPeriod $period,
        array $extra = [],
        ?callable $where = null,
    ): array {
        $utc = new DateTimeZone('UTC');

        try {
            $query = $entity::query()
                ->where($property, '>=', $period->from->setTimezone($utc))
                ->where($property, '<', $period->to->setTimezone($utc));
            if ($where !== null) {
                $query = $where($query) ?? $query;
            }
            $columns = [new Fragment($dbColumn . ' as chart_t')];
            foreach ($extra as $alias => $column) {
                $columns[] = new Fragment($column . ' as chart_' . $alias);
            }
            $select = $query->buildQuery();
            $select->columns($columns);
            $raw = $select->fetchAll();
        } catch (Throwable $e) {
            logs()->warning('admin.chart.rows_failed', ['entity' => $entity, 'error' => $e->getMessage()]);

            return [];
        }

        $out = [];
        foreach ($raw as $row) {
            $at = $row['chart_t'] ?? null;
            if ($at === null) {
                continue;
            }
            $when = $at instanceof DateTimeInterface
                ? $at->getTimestamp()
                : ( new DateTimeImmutable((string) $at, $utc) )->getTimestamp();
            $item = ['t' => $when];
            foreach (array_keys($extra) as $alias) {
                $item[$alias] = $row['chart_' . $alias] ?? null;
            }
            $out[] = $item;
        }

        return $out;
    }
}
