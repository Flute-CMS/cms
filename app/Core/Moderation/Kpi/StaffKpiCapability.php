<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;
use Flute\Core\Ai\Capabilities\Change;
use Flute\Core\Ai\Capabilities\Support\SettingsWrite;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Moderation\Kpi\Surfaces\KpiSettings;
use InvalidArgumentException;

/** Read-only staff numbers for the AI and MCP clients; decisions and closing a period stay on the period screen. */
#[Capability(
    'staff_kpi',
    summary: 'Staff performance: periods with every admin\'s numbers against the norm, one admin\'s numbers, norms (conditions, bonus, warning), settings',
)]
final class StaffKpiCapability
{
    #[Method(
        permission: KpiPolicy::VIEW,
        summary: 'summary(period_id = 0, user_id = 0) — rows with numbers and the norm verdict: of a stored period (period_id), of the running period counted now (period_id = 0), narrowed to one admin account (user_id); each row: user_id, name, group, values {metric: number}, met (true | false | null), skip, reward, warn, decision',
    )]
    public function summary(int $period_id = 0, int $user_id = 0): array
    {
        if ($period_id > 0) {
            $period = app(Periods::class)->find($period_id) ?? throw new InvalidArgumentException(
                'No period ' . $period_id . '.',
            );
            $rows = array_map(RowsTable::fromStored(...), app(Periods::class)->rows($period));
            $head = self::period($period);
        } else {
            [$first, $last] = Periods::window();
            $rows = array_values(app(Live::class)->team());
            $head = ['id' => 0, 'days' => $first . '..' . $last, 'status' => 'running', 'server_id' => 0];
        }
        if ($user_id > 0) {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => (int) $r['user'] === $user_id));
        }
        $names = RowsTable::names(array_map(static fn(array $r): int => (int) $r['user'], $rows));
        $roster = app(Roster::class);
        $metrics = app(StaffMetrics::class);

        return [
            'period' => $head,
            'metrics' => array_map(static fn(string $k): array => [
                'key' => $k,
                'label' => $metrics->label($k),
                'unit' => $metrics->unit($k),
            ], RowsTable::keys($rows)),
            'rows' => array_map(static fn(array $r): array => [
                'user_id' => (int) $r['user'],
                'name' => $names[(int) $r['user']] ?? null,
                'group' => $roster->groupLabel((string) $r['group']),
                'values' => $r['values'],
                'met' => $r['met'],
                'skip' => $r['skip'],
                'reward' => $r['reward'],
                'warn' => (bool) $r['warn'],
                'decision' => $r['decision'] ?? null,
            ], $rows),
        ];
    }

    #[Method(
        permission: KpiPolicy::VIEW,
        summary: 'periods(limit = 20) — stored periods newest first: id, days, status (draft | closed), server_id (0 = all servers)',
    )]
    public function periods(int $limit = 20): array
    {
        return array_map(self::period(...), app(Periods::class)->list(max(1, min(100, $limit))));
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'norms() — norms: id, group (role id as text, "" = any), server_id (0 = all), conditions [{metric, op (>= | <=), value, per?}], reward, warn, active; plus metrics usable in conditions (key, label, unit: seconds values are in seconds, per = share in percent of two count metrics) and groups (key => role name)',
    )]
    public function norms(): array
    {
        $metrics = app(StaffMetrics::class);

        return [
            'norms' => array_map(
                static fn(StaffNorm $n): array => self::normRow($n) + ['id' => $n->id],
                app(Norms::class)->all(),
            ),
            'metrics' => array_map(static fn(string $k): array => [
                'key' => $k,
                'label' => $metrics->label($k),
                'unit' => $metrics->unit($k),
            ], array_keys($metrics->all())),
            'groups' => app(Roster::class)->groups(),
        ];
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'save_norm(id = 0, group?, server_id?, conditions?, reward?, warn?, active?) — create a norm (id = 0) or change one; conditions as norms() shows, all must hold; reward = the bonus ceiling in balance units (null = none); one norm per group and server',
        writes: StaffNorm::class,
        approve: true,
    )]
    public function save_norm(
        int $id = 0,
        ?string $group = null,
        ?int $server_id = null,
        ?array $conditions = null,
        float|string|null $reward = null,
        ?bool $warn = null,
        ?bool $active = null,
    ): Change {
        $norms = app(Norms::class);
        $norm = $id > 0 ? $norms->find($id) ?? throw new InvalidArgumentException('No norm ' . $id . '.') : null;
        $before = $norm === null ? null : self::normRow($norm);
        $data = $before ?? [
            'group' => '',
            'server_id' => 0,
            'conditions' => [],
            'reward' => null,
            'warn' => true,
            'active' => true,
        ];
        try {
            $saved = $norms->save($norm, [
                'group' => $group ?? $data['group'],
                'server' => $server_id ?? $data['server_id'],
                'conditions' => $conditions ?? $data['conditions'],
                'reward' => $reward ?? $data['reward'],
                'warn' => $warn ?? $data['warn'],
                'active' => $active ?? $data['active'],
            ]);
        } catch (KpiDenied $e) {
            throw new InvalidArgumentException(
                implode('; ', array_map(
                    static fn(string $f, string $m): string => $f . ': ' . $m,
                    array_keys($e->errors),
                    $e->errors,
                )) ?: $e->getMessage(),
            );
        }
        Live::forget();
        $label = ( $before === null ? 'add' : 'edit' ) . ' staff norm #' . $saved->id;

        return $before === null
            ? Change::created(StaffNorm::class, $saved->id, self::normRow($saved), $label)
            : Change::updated(StaffNorm::class, $saved->id, $before, self::normRow($saved), $label);
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'delete_norm(id) — remove a norm; closed periods keep their copy; final, cannot be undone',
        writes: StaffNorm::class,
        approve: true,
    )]
    public function delete_norm(int $id): array
    {
        $norms = app(Norms::class);
        $norms->delete($norms->find($id) ?? throw new InvalidArgumentException('No norm ' . $id . '.'));
        Live::forget();

        return ['deleted' => $id, 'final' => true];
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'recompute(period_id) — count a draft period again from the source data; decisions stay where the verdict did not change, others go back to pending; final',
        writes: StaffPeriod::class,
        approve: true,
    )]
    public function recompute(int $period_id): array
    {
        $periods = app(Periods::class);
        $period = $periods->find($period_id) ?? throw new InvalidArgumentException('No period ' . $period_id . '.');
        if (!app(KpiPolicy::class)->edit(user()->getCurrentUser(), $period)) {
            throw new InvalidArgumentException((string) __('staff_kpi.denied.closed'));
        }
        $periods->recompute($period, user()->getCurrentUser()?->id);

        return ['recomputed' => $period_id, 'rows' => count($periods->rows($period)), 'final' => true];
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'settings() — the staff numbers settings: key, value, kind, min, max, options',
    )]
    public function settings(): array
    {
        return SettingsWrite::list(new KpiSettings(), 'staff_kpi');
    }

    #[Method(
        permission: KpiPolicy::MANAGE,
        summary: 'configure(key, value) — change one setting from settings() (e.g. configure("period", "month")); several values of a list as text separated by commas',
        writes: Change::FILE,
        undo: true,
    )]
    public function configure(string $key, string|int|bool $value): ?Change
    {
        return SettingsWrite::set(new KpiSettings(), 'staff_kpi', $key, $value);
    }

    /** @return array{id: int, days: string, status: string, server_id: int} */
    private static function period(StaffPeriod $p): array
    {
        return [
            'id' => $p->id,
            'days' => $p->startsOn . '..' . $p->endsOn,
            'status' => $p->status,
            'server_id' => $p->serverId,
        ];
    }

    /** @return array<string, mixed> */
    private static function normRow(StaffNorm $n): array
    {
        return [
            'group' => $n->groupKey,
            'server_id' => $n->serverId,
            'conditions' => $n->conditions,
            'reward' => $n->reward,
            'warn' => $n->warnOnFail,
            'active' => $n->isActive,
        ];
    }
}
