<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Throwable;

/**
 * Named chart data sources that period-aware chart cards reload from and paint from first on the server.
 * A resolver returns `['labels' => $period->labels(), 'x' => $period->x(), 'series' => [['name', 'data']], 'stats' => [['label', 'value']]?]`.
 * Resolvers validate `$params`: the card's fixed params plus its filter selections, straight from the query string.
 */
final class ChartSources
{
    /** @var array<string, array{permission: string|list<string>, resolve: callable(ChartPeriod, array<array-key, mixed>): array<string, mixed>}> */
    private static array $sources = [];

    /** @var array<string, array{group: string, label: string, type: string, params: array<string, mixed>}> */
    private static array $described = [];

    /**
     * @param string|list<string> $permission any of them grants access
     * @param callable(ChartPeriod, array<array-key, mixed>): array<string, mixed> $resolve
     */
    public static function register(string $name, string|array $permission, callable $resolve): void
    {
        self::$sources[$name] = ['permission' => $permission, 'resolve' => $resolve];
    }

    /**
     * Puts a registered source on the analytics screen; a source nobody describes stays off it.
     *
     * @param array<string, mixed> $params
     */
    public static function describe(
        string $name,
        string $group,
        string $labelKey,
        string $type = 'line',
        array $params = [],
    ): void {
        self::$described[$name] = ['group' => $group, 'label' => $labelKey, 'type' => $type, 'params' => $params];
    }

    /**
     * Described sources this viewer may see, by group, in the order they were described.
     *
     * @param null|callable(string): bool $can
     * @return array<string, array<string, array{group: string, label: string, type: string, params: array<string, mixed>}>>
     */
    public static function described(?callable $can = null): array
    {
        $groups = [];
        foreach (self::$described as $name => $description) {
            if (self::allowed($name, $can)) {
                $groups[$description['group']][$name] = $description;
            }
        }

        return $groups;
    }

    /** @return list<string> every registered source name */
    public static function all(): array
    {
        return array_keys(self::$sources);
    }

    public static function has(string $name): bool
    {
        return isset(self::$sources[$name]);
    }

    /** @param null|callable(string): bool $can the viewer's permission check; the signed-in user's by default */
    public static function allowed(string $name, ?callable $can = null): bool
    {
        if (!isset(self::$sources[$name])) {
            return false;
        }
        foreach ((array) self::$sources[$name]['permission'] as $permission) {
            if ($can !== null ? $can($permission) : user()->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One number for a resolved config: its `total` when the source gives one
     * (averages, ratios), else sum|avg|max|last over the first series. Null
     * when the period has no data at all.
     *
     * @param array<string, mixed> $cfg
     */
    public static function total(array $cfg, string $agg = 'sum'): int|float|null
    {
        if (isset($cfg['total']) && ( is_int($cfg['total']) || is_float($cfg['total']) )) {
            return $cfg['total'];
        }
        $data = (array) ( $cfg['series'][0]['data'] ?? [] );
        $known = array_values(array_map(
            static fn($v): float => (float) $v,
            array_filter($data, static fn($v): bool => is_int($v) || is_float($v)),
        ));
        if ($known === []) {
            return null;
        }

        $value = match ($agg) {
            'avg' => array_sum($known) / count($known),
            'max' => max($known),
            'last' => $known[count($known) - 1],
            default => array_sum($known),
        };

        return floor($value) === $value ? (int) $value : round($value, 2);
    }

    /**
     * Chart config for the kit, or null for an unknown/forbidden source.
     *
     * @param array<array-key, mixed> $params
     * @param null|callable(string): bool $can
     * @return array<string, mixed>|null
     */
    public static function resolve(string $name, ChartPeriod $period, array $params = [], ?callable $can = null): ?array
    {
        if (!self::allowed($name, $can)) {
            return null;
        }

        try {
            $data = self::$sources[$name]['resolve']($period, $params);
        } catch (Throwable $e) {
            logs()->warning('admin.chart.source_failed', ['source' => $name, 'error' => $e->getMessage()]);
            $data = ['labels' => $period->labels(), 'x' => $period->x(), 'series' => []];
        }

        return $data + ['period' => $period->toArray()];
    }
}
