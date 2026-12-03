<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Kpi\Settings;
use Flute\Core\Moderation\Kpi\StaffMetrics;

final class RowsTable
{
    public const FILTERS = ['group', 'met'];

    private const T = 'staff_kpi.admin.table.';

    /**
     * A stored row or a counted one, in one shape.
     *
     * @return array<string, mixed>
     */
    public static function fromStored(StaffPeriodRow $row): array
    {
        return [
            'id' => $row->id,
            'user' => $row->userId,
            'player' => $row->playerId,
            'group' => $row->groupKey,
            'values' => $row->values,
            'norm' => $row->norm,
            'met' => $row->normMet,
            'skip' => $row->skipReason,
            'reward' => $row->reward,
            'warn' => $row->warn,
            'decision' => $row->decision,
            'comment' => $row->comment,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows {@see fromStored()} or the calculator's rows
     * @param bool $decisions show the decision and let a row open its decision form
     */
    public static function make(string $id, array $rows, TableState $state, bool $decisions): Table
    {
        $metrics = app(StaffMetrics::class);
        $roster = app(Roster::class);
        $keys = self::keys($rows);
        $chosen = $state->filters();
        $rows = array_values(array_filter(
            $rows,
            static fn(array $r): bool => (
                ( $chosen['group'] ?? '' ) === ''
                || $r['group'] === (string) $chosen['group']
            )
            && match ((string) ( $chosen['met'] ?? '' )) {
                '1' => $r['met'] === true,
                '0' => $r['met'] === false,
                default => true,
            },
        ));
        $names = self::names(array_map(static fn(array $r): int => (int) $r['user'], $rows));
        $rows = array_map(
            static fn(array $r): array => $r + ['_href' => route('admin.players.user', ['user' => $r['user']])],
            $rows,
        );
        $sort = $state->sort();
        if ($sort !== null) {
            usort($rows, static function (array $a, array $b) use ($sort, $names): int {
                $value = static fn(array $r): mixed => match ($sort) {
                    'who' => mb_strtolower($names[$r['user']] ?? ''),
                    'reward' => (float) ( $r['reward'] ?? 0 ),
                    'state' => $r['met'] === null ? -1 : (int) $r['met'],
                    default => $r['values'][$sort] ?? -1,
                };

                return $value($a) <=> $value($b);
            });
            if ($state->direction() === 'desc') {
                $rows = array_reverse($rows);
            }
        }

        $columns = [
            Column::make('who', self::T . 'who')
                ->sortable()
                ->render(static fn($v, array $r): string => sprintf(
                    '%s<br><span class="flute-cell-muted">%s</span>',
                    e($names[$r['user']] ?? '#' . $r['user']),
                    e($roster->groupLabel((string) $r['group'])),
                )),
            // The verdict next to the name: on a narrow screen the numbers scroll, the verdict stays in sight.
            Column::make('state', self::T . 'state')
                ->sortable()
                ->render(static fn($v, array $r): string => self::state($r)),
        ];
        foreach ($keys as $key) {
            $columns[] = Column::make($key, $metrics->label($key))
                ->sortable()
                ->align('right')
                ->render(static fn($v, array $r): string => e($metrics->format($key, $r['values'][$key] ?? null)));
        }
        $columns[] = Column::make('reward', self::T . 'reward')
            ->sortable()
            ->align('right')
            ->render(static fn($v, array $r): string => e(
                $r['reward'] === null ? '—' : number_format((float) $r['reward'], 2, ',', ' '),
            ));
        $columns[] = Column::make('warn', self::T . 'warn')->render(static fn($v, array $r): string => $r['warn']
            ? '<span class="flute-badge flute-badge--warning">' . e(__(self::T . 'warn_yes')) . '</span>'
            : '—');
        if ($decisions) {
            $columns[] = Column::make('decision', self::T . 'decision')->render(static fn(
                $v,
                array $r,
            ): string => sprintf(
                '<span class="flute-badge flute-badge--%s">%s</span>%s',
                $r['decision'] === StaffPeriodRow::APPROVED
                    ? 'success'
                    : ( $r['decision'] === StaffPeriodRow::SKIPPED ? 'muted' : 'neutral' ),
                e(__('staff_kpi.decision.' . $r['decision'])),
                $r['comment'] ? '<br><span class="flute-cell-muted">' . e($r['comment']) . '</span>' : '',
            ));
        }

        $groups = $roster->groups();

        return Table::make($id)
            ->columns($columns)
            ->filters([
                Filter::choices('group', (string) __(self::T . 'group'), $groups),
                Filter::choices('met', (string) __(self::T . 'met'), [
                    '1' => (string) __(self::T . 'met_yes'),
                    '0' => (string) __(self::T . 'met_no'),
                ]),
            ])
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->emptyText(self::T . 'empty')
            ->prop('emptyHint', self::T . 'empty_hint');
    }

    /**
     * Metrics shown: the columns of the settings, then whatever the norms of these rows use.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    public static function keys(array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            foreach (array_keys((array) $row['values']) as $key) {
                $keys[$key] = true;
            }
        }
        $ordered = array_values(array_filter(Settings::columns(), static fn(string $k): bool => isset($keys[$k])));

        return array_values(array_unique([...$ordered, ...array_keys($keys)]));
    }

    /** The verdict of the norm as a word with its tone, or why the row is not rated. */
    public static function state(array $row): string
    {
        [$tone, $key] = match (true) {
            $row['skip'] !== null => ['muted', 'skip.' . $row['skip']],
            $row['met'] === true => ['success', 'met'],
            $row['met'] === false => ['danger', 'missed'],
            default => ['muted', 'skip.no_norm'],
        };

        return '<span class="flute-badge flute-badge--' . $tone . '">' . e(__('staff_kpi.verdict.' . $key)) . '</span>';
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    public static function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (db()
            ->select('id', 'name')
            ->from('users')
            ->where('id', 'IN', new Parameter($ids))
            ->fetchAll() as $row) {
            $out[(int) $row['id']] = (string) $row['name'];
        }

        return $out;
    }
}
