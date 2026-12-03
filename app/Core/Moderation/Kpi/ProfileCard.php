<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

/** "My numbers": the admin's own running period on their profile; colleagues never see each other's. */
final class ProfileCard extends ProfileOverviewCard
{
    public function getId(): string
    {
        return 'staff_kpi.card';
    }

    public function getTitle(): string
    {
        return (string) __('staff_kpi.card.title');
    }

    public function getIcon(): string
    {
        return 'sl.linear.chart-2';
    }

    public function getOrder(): int
    {
        return 62;
    }

    /** The owner (when the site allows it) or someone who sees all staff numbers; and only for staff. */
    public function canView(User $user): bool
    {
        $viewer = user()->getCurrentUser();
        if ($viewer === null) {
            return false;
        }
        $own = $viewer->id === $user->id && Settings::on('own_visible');
        if (!$own && !KpiPolicy::holds($viewer, KpiPolicy::VIEW)) {
            return false;
        }

        return app(Roster::class)->isStaff($user);
    }

    public function getContent(User $user): string
    {
        // Asked again: a card is never drawn for somebody the check above would turn away.
        if (!$this->canView($user)) {
            return '';
        }
        $live = app(Live::class)->of($user->id);
        [$first, $last] = Periods::window();
        $values = [];
        foreach (Present::values($live['values'] ?? []) as $fact) {
            $values[$fact['label']] = $fact['value'];
        }

        return (string) view('flute::partials.profile.overview.staff', [
            'days' => Notifications::days($first, $last),
            'verdict' => $live === null
                ? Present::verdict(null, StaffPeriodRow::NO_NORM)
                : array_slice(Present::live($live), 0, 2),
            'checks' => $live === null ? [] : Present::checks($live['checks']),
            'values' => $values,
            'last' => self::last($user->id),
        ]);
    }

    /** @return array{days: string, verdict: string, reward: ?string, warn: bool}|null the last closed period */
    private static function last(int $userId): ?array
    {
        $row = StaffPeriodRow::query()
            ->where('user_id', $userId)
            ->where('period_id', 'IN', db()->select('id')->from('staff_periods')->where('status', StaffPeriod::CLOSED))
            ->orderBy('period_id', 'DESC')
            ->fetchOne();
        $period = $row === null ? null : StaffPeriod::findByPK($row->periodId);
        if ($row === null || $period === null) {
            return null;
        }

        return [
            'days' => Notifications::days($period->startsOn, $period->endsOn),
            'verdict' => Present::verdict($row->normMet, $row->skipReason)[1],
            'reward' =>
                $row->decision === StaffPeriodRow::APPROVED && $row->reward !== null
                    ? number_format((float) $row->reward, 2, ',', ' ')
                    : null,
            'warn' => $row->decision === StaffPeriodRow::APPROVED && $row->warn,
        ];
    }
}
