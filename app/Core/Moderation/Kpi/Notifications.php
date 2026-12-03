<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;

/** The result of a period to each admin, a reminder before the end, a ready draft to those who pay. */
final class Notifications implements NotificationTemplateProviderInterface
{
    private const TEMPLATES = [
        'period_result' => ['sl.linear.chart-2', ['days', 'result', 'reward', 'warn']],
        'norm_at_risk' => ['sl.linear.hourglass', ['days', 'left']],
        'period_ready' => ['sl.linear.clipboard-text', ['days']],
    ];

    public function getModuleName(): string
    {
        return 'staff_kpi';
    }

    public function getNotificationTemplates(): array
    {
        $templates = [];
        foreach (self::TEMPLATES as $name => [$icon, $names]) {
            $variables = [];
            foreach ([...$names, 'url'] as $variable) {
                $variables[$variable] = 'staff_kpi.notify.vars.' . $variable;
            }
            $templates[] = [
                'key' => 'staff_kpi.' . $name,
                'title' => "staff_kpi.notify.{$name}.title",
                'content' => "staff_kpi.notify.{$name}.content",
                'icon' => $icon,
                'channels' => ['inapp'],
                'variables' => $variables,
                'components' => [[
                    'type' => 'actions',
                    'buttons' => [['label' => 'staff_kpi.notify.open', 'type' => 'primary', 'url' => '{url}']],
                ]],
                'priority' => 50,
            ];
        }

        return $templates;
    }

    public static function result(StaffPeriodRow $row, StaffPeriod $period, ?float $paid): void
    {
        $user = User::findByPK($row->userId);
        if (!$user instanceof User || !Settings::on('notify_result')) {
            return;
        }
        notify('staff_kpi.period_result', $user, [
            'days' => self::days($period->startsOn, $period->endsOn),
            'result' => (string) __('staff_kpi.notify.result.' . match ($row->normMet) {
                true => 'met',
                false => 'missed',
                null => 'unrated',
            }),
            'reward' => $paid === null ? '—' : number_format($paid, 2, ',', ' '),
            'warn' => (string) __($row->decision === StaffPeriodRow::APPROVED && $row->warn ? 'def.yes' : 'def.no'),
            'url' => self::profile($user),
        ]);
    }

    public static function atRisk(User $user, string $first, string $last, int $daysLeft): void
    {
        if (Settings::on('notify_risk')) {
            notify('staff_kpi.norm_at_risk', $user, [
                'days' => self::days($first, $last),
                'left' => (string) $daysLeft,
                'url' => self::profile($user),
            ]);
        }
    }

    public static function ready(StaffPeriod $period): void
    {
        if (!Settings::on('notify_ready')) {
            return;
        }
        foreach (self::payers() as $user) {
            notify('staff_kpi.period_ready', $user, [
                'days' => self::days($period->startsOn, $period->endsOn),
                'url' => (string) url(StaffKpiNav::period($period->id)),
            ]);
        }
    }

    public static function days(string $first, string $last): string
    {
        return date('d.m', (int) strtotime($first)) . '–' . date('d.m.Y', (int) strtotime($last));
    }

    private static function profile(User $user): string
    {
        return (string) url(route('profile.show', ['id' => $user->getUrl()]));
    }

    /** @return list<User> holders of the payout right, through their roles */
    private static function payers(): array
    {
        $ids = db()
            ->select('ur.user_id')
            ->from('user_roles AS ur')
            ->innerJoin('role_permissions', 'rp')
            ->on('rp.role_id', 'ur.role_id')
            ->innerJoin('permissions', 'p')
            ->on('p.id', 'rp.permission_id')
            ->where('p.name', 'IN', new Parameter([KpiPolicy::PAYOUT, 'admin.boss']))
            ->distinct()
            ->fetchAll();

        return array_values(array_filter(array_map(static fn(array $row): ?User => User::findByPK(
            (int) $row['user_id'],
        ), $ids)));
    }
}
