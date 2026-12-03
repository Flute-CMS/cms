<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\InboxRefused;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Support\FluteRequest;

/** "Staff numbers" on the staff workplace, the behind first; read only, deciding and closing live on the period screen. */
final class KpiList implements StaffListSource, HasIcon
{
    public function key(): string
    {
        return 'staff_kpi.team';
    }

    public function label(): string
    {
        return (string) __('staff_kpi.staff_list');
    }

    public function icon(): string
    {
        return 'sl.linear.chart-2';
    }

    public function permission(): string
    {
        return KpiPolicy::VIEW;
    }

    public function page(InboxQuery $query): InboxPage
    {
        $rows = array_values(app(Live::class)->team());
        usort($rows, static fn(array $a, array $b): int => self::rank($a) <=> self::rank($b));
        $names = RowsTable::names(array_map(static fn(array $r): int => $r['user'], $rows));
        if ($query->search !== '') {
            $needle = mb_strtolower($query->search);
            $rows = array_values(array_filter($rows, static fn(array $r): bool => str_contains(
                mb_strtolower($names[$r['user']] ?? ''),
                $needle,
            )));
        }
        $slice = array_slice($rows, ( $query->page - 1 ) * $query->perPage, $query->perPage);

        return new InboxPage(
            array_map(static fn(array $r): InboxItem => self::record(
                $r,
                $names[$r['user']] ?? '#' . $r['user'],
            ), $slice),
            count($rows),
            ( $query->page * $query->perPage ) < count($rows),
        );
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        $row = app(Live::class)->of((int) $id);

        return $row === null ? null : self::record($row, RowsTable::names([(int) $id])[(int) $id] ?? '#' . $id);
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        throw new InboxRefused((string) __('staff_kpi.denied.read_only'));
    }

    /** @param array<string, mixed> $row */
    private static function record(array $row, string $name): InboxItem
    {
        [$tone, $word] = Present::live($row);
        $facts = [];
        foreach (Present::checks($row['checks']) as $check) {
            $facts[] = ['label' => $check['label'], 'value' => $check['now']];
        }
        if ($facts === []) {
            $facts = Present::values($row['values']);
        }

        return new InboxItem(
            (string) $row['user'],
            $name,
            object: app(Roster::class)->groupLabel((string) $row['group']),
            state: $word,
            tone: match ($tone) {
                'success' => Badge::TONE_SUCCESS,
                'danger' => Badge::TONE_DANGER,
                'warning' => Badge::TONE_WARNING,
                default => Badge::TONE_NEUTRAL,
            },
            facts: array_values($facts),
            playerId: $row['player'],
            userId: $row['user'],
        );
    }

    private static function rank(array $row): int
    {
        return match (Present::live($row)[2]) {
            'missed', 'behind' => 0,
            'pace' => 1,
            'met' => 3,
            default => 2,
        };
    }
}
