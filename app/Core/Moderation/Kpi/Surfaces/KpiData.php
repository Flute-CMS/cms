<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\PersonalDataContributor;

/** An admin's rows of periods. Erasing keeps them (the history of bonuses paid) and drops the comments. */
final class KpiData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'staff_kpi';
    }

    public function export(User $user): array
    {
        $out = [];
        foreach (StaffPeriodRow::query()->where('user_id', $user->id)->orderBy('period_id')->fetchAll() as $row) {
            $period = StaffPeriod::findByPK($row->periodId);
            $out[] = [
                'period' => $period === null ? null : $period->startsOn . '..' . $period->endsOn,
                'group' => $row->groupKey,
                'values' => $row->values,
                'norm_met' => $row->normMet,
                'reward' => $row->reward,
                'warn' => $row->warn,
                'decision' => $row->decision,
                'comment' => $row->comment,
            ];
        }

        return $out;
    }

    public function erase(User $user): void
    {
        db()->update('staff_period_rows', ['comment' => null], ['user_id' => $user->id])->run();
    }
}
