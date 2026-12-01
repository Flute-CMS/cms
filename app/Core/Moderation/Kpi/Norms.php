<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Services\AuditLogService;

/** The reference of norms: what a group on a server must reach, checked against a row's numbers. */
final class Norms
{
    public const OPS = ['>=', '<='];
    public const MAX_CONDITIONS = 10;
    public const MAX_REWARD = 99999999.99;

    public function __construct(
        private readonly StaffMetrics $metrics,
        private readonly Roster $roster,
    ) {
    }

    /** @return list<StaffNorm> */
    public function all(): array
    {
        return array_values(StaffNorm::query()->orderBy('group_key')->orderBy('server_id')->fetchAll());
    }

    public function find(int $id): ?StaffNorm
    {
        return $id > 0 ? StaffNorm::findByPK($id) : null;
    }

    /**
     * The norm a member is rated by: the group on this server, the group anywhere, anyone on this server, anyone.
     * A norm is passed over when none of its conditions rated in this period asks for "at least": a remainder of
     * ceilings alone would be kept by doing nothing.
     *
     * @param array<string, StaffNorm>|null $index from {@see index()}, so a whole roster reads the table once
     * @param null|callable(array<string, mixed>): bool $rated whether a condition is rated in this period
     */
    public function pick(string $group, int $serverId, ?array $index = null, ?callable $rated = null): ?StaffNorm
    {
        $index ??= $this->index();
        foreach ([[$group, $serverId], [$group, 0], ['', $serverId], ['', 0]] as [$g, $s]) {
            $norm = $index[$g . '|' . $s] ?? null;
            $left = $norm === null
                ? []
                : ( $rated === null ? $norm->conditions : array_filter($norm->conditions, $rated) );
            foreach ($left as $c) {
                if (( $c['op'] ?? '>=' ) === '>=') {
                    return $norm;
                }
            }
        }

        return null;
    }

    /** @return array<string, StaffNorm> active norms by `group|server` */
    public function index(): array
    {
        $out = [];
        foreach (StaffNorm::query()->where('is_active', true)->fetchAll() as $norm) {
            $out[$norm->groupKey . '|' . $norm->serverId] = $norm;
        }

        return $out;
    }

    /**
     * @param array{group?: string, server?: int, conditions?: list<array<string, mixed>>, reward?: mixed, warn?: bool, active?: bool} $data
     * @throws KpiDenied `norm` with errors at the fields
     */
    public function save(?StaffNorm $norm, array $data, ?int $actorId = null): StaffNorm
    {
        $conditions = $this->conditions($data['conditions'] ?? []);
        $raw = $data['reward'] ?? null;
        $raw = is_string($raw) ? str_replace(',', '.', trim($raw)) : $raw;
        $reward = is_numeric($raw) ? round((float) $raw, 2) : null;
        $errors = [];
        if ($conditions === []) {
            $errors['conditions'] = (string) __('staff_kpi.norms.errors.empty');
        }
        $invalid = $reward === null ? $raw !== null && $raw !== '' : $reward < 0 || $reward > self::MAX_REWARD;
        if ($invalid) {
            $errors['reward'] = (string) __('staff_kpi.norms.errors.reward');
        }
        $group = trim((string) ( $data['group'] ?? '' ));
        $server = max(0, (int) ( $data['server'] ?? 0 ));
        if ($group !== '' && !array_key_exists($group, $this->roster->groups())) {
            $errors['group'] = (string) __('staff_kpi.norms.errors.group');
        }
        $twin = StaffNorm::findOne(['groupKey' => $group, 'serverId' => $server]);
        if ($twin !== null && $twin->id !== ( $norm->id ?? null )) {
            $errors['group'] = (string) __('staff_kpi.norms.errors.twin');
        }
        if ($errors !== []) {
            throw new KpiDenied('norm', $errors);
        }

        $norm ??= new StaffNorm();
        $before = isset($norm->id) ? self::snapshot($norm) : null;
        $norm->groupKey = $group;
        $norm->serverId = $server;
        $norm->conditions = $conditions;
        $norm->reward = $reward;
        $norm->warnOnFail = (bool) ( $data['warn'] ?? true );
        $norm->isActive = (bool) ( $data['active'] ?? true );
        $norm->saveOrFail();
        app(AuditLogService::class)->record(
            $before === null ? 'staff_kpi.norm.created' : 'staff_kpi.norm.updated',
            'staff_kpi_norm',
            $norm->id,
            ['before' => $before, 'after' => self::snapshot($norm)],
        );

        return $norm;
    }

    public function delete(StaffNorm $norm): void
    {
        $snapshot = self::snapshot($norm);
        $id = $norm->id;
        $norm->delete();
        app(AuditLogService::class)->record('staff_kpi.norm.deleted', 'staff_kpi_norm', $id, ['before' => $snapshot]);
    }

    /** @return list<string> metrics the norm names that nobody declares now (their module is gone) */
    public function unknown(StaffNorm|array $norm): array
    {
        $out = [];
        foreach ($norm instanceof StaffNorm ? $norm->conditions : (array) ( $norm['conditions'] ?? [] ) as $c) {
            foreach ([$c['metric'] ?? '', $c['per'] ?? null] as $key) {
                if (is_string($key) && $key !== '' && $this->metrics->get($key) === null) {
                    $out[] = $key;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Each condition against the numbers. A metric without data leaves its condition and the norm unrated;
     * a share with a zero denominator counts as kept.
     *
     * @param list<array<string, mixed>> $conditions
     * @param array<string, int|null> $values
     * @return array{met: ?bool, checks: list<array{metric: string, op: string, value: float, per: ?string, actual: ?float, ok: ?bool}>}
     */
    public static function evaluate(array $conditions, array $values): array
    {
        $checks = [];
        $met = true;
        $unknown = false;
        foreach ($conditions as $c) {
            $metric = (string) ( $c['metric'] ?? '' );
            $per = isset($c['per']) && $c['per'] !== '' ? (string) $c['per'] : null;
            $op = (string) ( $c['op'] ?? '>=' );
            $want = (float) ( $c['value'] ?? 0 );
            $actual = $values[$metric] ?? null;
            $base = $per === null ? null : $values[$per] ?? null;
            if ($actual === null || $per !== null && $base === null) {
                $ok = null;
                $share = null;
            } elseif ($per !== null) {
                $share = $base === 0 ? null : round(( $actual / $base ) * 100, 1);
                $ok = $share === null || ( $op === '<=' ? $share <= $want : $share >= $want );
            } else {
                $share = (float) $actual;
                $ok = $op === '<=' ? $actual <= $want : $actual >= $want;
            }
            $checks[] = [
                'metric' => $metric,
                'op' => $op,
                'value' => $want,
                'per' => $per,
                'actual' => $share,
                'ok' => $ok,
            ];
            $unknown = $unknown || $ok === null && !( $per !== null && $base === 0 );
            $met = $met && $ok !== false;
        }

        return ['met' => $unknown ? null : $met, 'checks' => $checks];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array{metric: string, op: string, value: float, per?: string}>
     * @throws KpiDenied
     */
    private function conditions(array $rows): array
    {
        $out = [];
        $errors = [];
        foreach (array_values($rows) as $i => $row) {
            $metric = trim((string) ( $row['metric'] ?? '' ));
            if ($metric === '') {
                continue;
            }
            $per = trim((string) ( $row['per'] ?? '' ));
            $op = (string) ( $row['op'] ?? '>=' );
            $value = $row['value'] ?? null;
            $declared = $this->metrics->get($metric);
            if ($declared === null) {
                $errors["conditions.{$i}.metric"] = (string) __('staff_kpi.norms.errors.metric');
            } elseif (!in_array($op, self::OPS, true)) {
                $errors["conditions.{$i}.op"] = (string) __('staff_kpi.norms.errors.op');
            } elseif (!is_numeric($value) || (float) $value < 0) {
                $errors["conditions.{$i}.value"] = (string) __('staff_kpi.norms.errors.value');
            } elseif (
                $per !== ''
                && (
                    $per === $metric
                    || $declared->unit() !== 'count'
                    || $this->metrics->get($per)?->unit() !== 'count'
                )
            ) {
                $errors["conditions.{$i}.per"] = (string) __('staff_kpi.norms.errors.per');
            }
            $out[] =
                ['metric' => $metric, 'op' => $op, 'value' => round((float) $value, 2)]
                + ( $per !== '' ? ['per' => $per] : [] );
        }
        if (count($out) > self::MAX_CONDITIONS) {
            $errors['conditions'] = (string) __('staff_kpi.norms.errors.many', ['n' => self::MAX_CONDITIONS]);
        }
        if ($errors !== []) {
            throw new KpiDenied('norm', $errors);
        }

        return $out;
    }

    /** @return array<string, mixed> what a closed period copies and the journal keeps */
    public static function snapshot(StaffNorm $norm): array
    {
        return [
            'id' => $norm->id ?? null,
            'group' => $norm->groupKey,
            'server' => $norm->serverId,
            'conditions' => $norm->conditions,
            'reward' => $norm->reward,
            'warn' => $norm->warnOnFail,
        ];
    }
}
