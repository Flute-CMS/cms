<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Players\Contracts\PlayerHistoryProvider;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\HistoryCursor;
use Flute\Core\Players\Values\HistoryEvent;
use Flute\Core\Players\Values\HistoryPage;

/** Closed periods in the timeline of a staff member: the verdict, the bonus, the warning. */
final class KpiHistory implements PlayerHistoryProvider
{
    public function source(): string
    {
        return 'staff_kpi';
    }

    public function events(Player $player, HistoryCursor $cursor): HistoryPage
    {
        $userId = isset($player->id) ? PlayerService::linkedUser($player)?->id : null;
        if ($userId === null || !KpiPolicy::holds(user()->getCurrentUser(), KpiPolicy::VIEW)) {
            return HistoryPage::empty();
        }
        $limit = max(1, $cursor->limit);
        $query = StaffPeriodRow::query()
            ->where('user_id', $userId)
            ->where('period_id', 'IN', db()->select('id')->from('staff_periods')->where('status', StaffPeriod::CLOSED))
            ->orderBy('period_id', 'DESC')
            ->limit($limit + 1);
        if (ctype_digit((string) $cursor->cursor)) {
            $query->where('period_id', '<', (int) $cursor->cursor);
        }
        $rows = array_values($query->fetchAll());
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $periods = [];
        if ($rows !== []) {
            foreach (StaffPeriod::query()
                ->where('id', 'IN', new Parameter(array_map(static fn(StaffPeriodRow $r): int => $r->periodId, $rows)))
                ->fetchAll() as $period) {
                $periods[$period->id] = $period;
            }
        }

        $events = [];
        foreach ($rows as $row) {
            $period = $periods[$row->periodId] ?? null;
            if ($period === null) {
                continue;
            }
            $approved = $row->decision === StaffPeriodRow::APPROVED;
            $events[] = new HistoryEvent(
                'staff_kpi.row:' . $row->id,
                'staff_kpi',
                (string) __('staff_kpi.history.title', ['days' => Notifications::days(
                    $period->startsOn,
                    $period->endsOn,
                )]),
                $period->closedAt ?? new DateTimeImmutable($period->endsOn),
                implode(' · ', array_filter([
                    Present::verdict($row->normMet, $row->skipReason)[1],
                    $approved && $row->reward !== null
                        ? (string) __('staff_kpi.history.reward', ['sum' => number_format(
                            (float) $row->reward,
                            2,
                            ',',
                            ' ',
                        )])
                        : '',
                    $approved && $row->warn ? (string) __('staff_kpi.history.warn') : '',
                ])),
                'sl.linear.chart-2',
                match (true) {
                    $approved && $row->warn => Badge::TONE_WARNING,
                    $row->normMet === true => Badge::TONE_SUCCESS,
                    $row->normMet === false => Badge::TONE_DANGER,
                    default => Badge::TONE_NEUTRAL,
                },
            );
        }

        return new HistoryPage($events, $more && $rows !== [] ? (string) end($rows)->periodId : null);
    }
}
