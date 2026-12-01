<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\User;

/** The two daily tasks: a draft for the period that ended, a reminder to those behind before the end. */
final class Tasks
{
    public function __construct(
        private readonly Periods $periods,
        private readonly Live $live,
    ) {
    }

    /** @return list<StaffPeriod> drafts made now; a period that exists or a roster that is empty makes none */
    public function draft(?DateTimeImmutable $now = null): array
    {
        [$first, $last] = Periods::previous($now);
        // A report per server keeps the one over every server too: site-wide work is paid there.
        $servers = Settings::perServer()
            ? [0, ...array_map(static fn(Server $s): int => $s->id, iterator_to_array(Server::findAll(), false))]
            : [0];
        $made = [];
        foreach ($servers as $serverId) {
            if (StaffPeriod::findOne(['startsOn' => $first, 'endsOn' => $last, 'serverId' => $serverId]) !== null) {
                continue;
            }
            try {
                $period = $this->periods->create($first, $last, $serverId);
            } catch (KpiDenied $e) {
                // Days already paid by a period made by hand.
                if ($e->reason === 'overlap') {
                    continue;
                }

                throw $e;
            }
            if ($period !== null) {
                $made[] = $period;
                Notifications::ready($period);
            }
        }

        return $made;
    }

    /** @return int how many were told; each admin once a period */
    public function remind(?DateTimeImmutable $now = null): int
    {
        $days = Settings::int('risk_days', 2, 0, 14);
        if ($days === 0) {
            return 0;
        }
        [$first, $last] = Periods::window($now);
        $today = ($now ?? new DateTimeImmutable())->setTimezone(Periods::zone())->format('Y-m-d');
        $left = (int) (new DateTimeImmutable($today))
            ->diff(new DateTimeImmutable($last))
            ->format('%r%a');
        if ($left > $days || $left < 0) {
            return 0;
        }
        $told = 0;
        foreach ($this->live->team() as $userId => $row) {
            $mark = "staff_kpi.risk.{$first}.{$userId}";
            if ($row['met'] !== false || cache()->has($mark)) {
                continue;
            }
            $user = User::findByPK($userId);
            if ($user instanceof User) {
                Notifications::atRisk($user, $first, $last, $left);
                cache()->set($mark, 1, ( $left + 2 ) * 86400);
                $told++;
            }
        }

        return $told;
    }
}
