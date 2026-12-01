<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

final class Settings
{
    public static function on(string $key): bool
    {
        return (bool) config('staff_kpi.' . $key, true);
    }

    public static function int(string $key, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int) config('staff_kpi.' . $key, $default)));
    }

    public static function monthly(): bool
    {
        return config('staff_kpi.period', 'week') === 'month';
    }

    public static function perServer(): bool
    {
        return (bool) config('staff_kpi.per_server', false);
    }

    /** @return list<int> role ids chosen as staff; empty = not chosen */
    public static function roles(): array
    {
        return self::ids(config('staff_kpi.roles', []));
    }

    /** @return list<string> metric keys shown as columns besides those of the norms */
    public static function columns(): array
    {
        $keys = config('staff_kpi.columns', [StaffMetrics::PLAY]);

        return array_values(array_unique(array_filter(
            array_map(trim(...), is_array($keys) ? array_map(strval(...), $keys) : explode(',', (string) $keys)),
            static fn(string $k): bool => $k !== '',
        )));
    }

    public static function warnReason(): string
    {
        $own = trim((string) config('staff_kpi.warn_reason', ''));

        return $own !== '' ? $own : (string) __('staff_kpi.warn_reason');
    }

    /** `HH:MM` of a daily task, the default when the setting is not a time. */
    public static function time(string $key, string $default): string
    {
        $value = trim((string) config('staff_kpi.' . $key, $default));

        return preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $value) === 1 ? $value : $default;
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(
            array_map(intval(...), $list),
            static fn(int $id): bool => $id > 0,
        )));
    }
}
