<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;

/** A row told the same way on the profile card, the player tab and the staff workplace. */
final class Present
{
    /**
     * Each rated condition of the row with how far it got: `progress` 0–100 for "at least", null for "at most".
     * A condition rated on one server is named with it.
     *
     * @param list<array{metric: string, op: string, value: float, per: ?string, actual: ?float, ok: ?bool, server?: string}> $checks the row's `checks`
     * @return list<array{label: string, now: string, ok: ?bool, progress: ?int, paced: bool}> `paced`: the number grows through the period, so it can be held against the days passed (a share cannot)
     */
    public static function checks(array $checks): array
    {
        $metrics = app(StaffMetrics::class);
        $out = [];
        foreach ($checks as $check) {
            $now = $check['actual'];
            $label = RowSurface::condition($check);
            $out[] = [
                'label' => isset($check['server']) ? $check['server'] . ' · ' . $label : $label,
                'now' => match (true) {
                    $now === null => '—',
                    $check['per'] !== null => $now . ' %',
                    default => $metrics->format($check['metric'], (int) $now),
                },
                'ok' => $check['ok'],
                'progress' =>
                    $check['op'] === '>=' && $now !== null
                        ? ( $check['value'] > 0 ? (int) min(100, round(( $now / $check['value'] ) * 100)) : 100 )
                        : null,
                'paced' => $check['op'] === '>=' && $check['per'] === null,
            ];
        }

        return $out;
    }

    /** @return array{0: string, 1: string} tone (success | danger | muted) and the word */
    public static function verdict(?bool $met, ?string $skip): array
    {
        return match (true) {
            $skip !== null => ['muted', (string) __('staff_kpi.verdict.skip.' . $skip)],
            $met === true => ['success', (string) __('staff_kpi.verdict.met')],
            $met === false => ['danger', (string) __('staff_kpi.verdict.missed')],
            default => ['muted', (string) __('staff_kpi.verdict.skip.no_norm')],
        };
    }

    /**
     * A row of the running period: a norm not met yet is "on pace" or "behind" by how much of the period has passed;
     * a share below its bar is behind whatever the day, only a broken ceiling is missed before the end.
     *
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string, 2: string} tone, the word, the state (met | pace | behind | missed | skip)
     */
    public static function live(array $row, ?float $elapsed = null): array
    {
        if ($row['skip'] !== null || $row['met'] !== false) {
            return [...self::verdict($row['met'], $row['skip']), $row['met'] === true ? 'met' : 'skip'];
        }
        $elapsed ??= Periods::elapsed();
        $behind = false;
        foreach ($row['checks'] as $check) {
            if ($check['ok'] !== false) {
                continue;
            }
            if ($check['op'] !== '>=') {
                return [...self::verdict(false, null), 'missed'];
            }
            $behind =
                $behind
                || $check['per'] !== null
                || $check['value'] <= 0
                || ( (float) $check['actual'] / $check['value'] ) < $elapsed;
        }

        return (
            $behind
                ? ['warning', (string) __('staff_kpi.pace.behind'), 'behind']
                : ['muted', (string) __('staff_kpi.pace.on'), 'pace']
        );
    }

    /** @param array<string, int|null> $values @return list<array{label: string, value: string}> */
    public static function values(array $values): array
    {
        $metrics = app(StaffMetrics::class);
        $out = [];
        foreach ($values as $key => $value) {
            $out[] = ['label' => $metrics->label((string) $key), 'value' => $metrics->format((string) $key, $value)];
        }

        return $out;
    }
}
