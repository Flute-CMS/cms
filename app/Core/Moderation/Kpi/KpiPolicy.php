<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;

/** Who may change a period and decide on its rows; asked by every screen, the assistant and the API. */
final class KpiPolicy
{
    public const MANAGE = 'admin.staff_kpi';
    public const VIEW = 'admin.staff_kpi.view';
    public const PAYOUT = 'admin.staff_kpi.payout';

    public static function holds(?User $user, string $right): bool
    {
        // The session user through the permission service (the superuser right and implied rights count).
        return $user !== null && Actor::fromUser($user)->can($right);
    }

    /** Recount, decide: a draft only. */
    public function edit(?User $by, object $period): bool
    {
        return $period instanceof StaffPeriod && $period->isDraft() && self::holds($by, self::MANAGE);
    }

    /** Close and pay: the payout right, a draft whose last day is over. */
    public function close(?User $by, object $period): bool
    {
        return (
            $period instanceof StaffPeriod
            && $period->isDraft()
            && self::holds($by, self::PAYOUT)
            && $period->endsOn < ( new DateTimeImmutable('now', Periods::zone()) )->format('Y-m-d')
        );
    }

    /** Nobody decides on their own row: a colleague with the right does. */
    public function decide(?User $by, object $row): bool
    {
        if (!$row instanceof StaffPeriodRow || !self::holds($by, self::MANAGE) || $row->userId === $by?->id) {
            return false;
        }
        $period = StaffPeriod::findByPK($row->periodId);

        return $period instanceof StaffPeriod && $period->isDraft();
    }
}
