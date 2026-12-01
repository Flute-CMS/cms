<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Contracts\StaffWarner;
use Flute\Core\Moderation\Events\StaffPeriodClosed;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Webhooks\WebhookService;
use Throwable;

/**
 * Closing a period: the numbers are fixed and the approved bonuses go to the balance in the transaction that
 * closes it, under the period's lock: a second click or a retry finds it closed. Warnings stay on the closed rows.
 */
final class Closing
{
    public const SOURCE = 'staff_kpi';

    public function __construct(
        private readonly Periods $periods,
    ) {
    }

    public static function sourceRef(int $periodId, int $userId): string
    {
        return "period:{$periodId}:admin:{$userId}";
    }

    /**
     * What still stands in the way of closing, as phrases; empty = may close.
     *
     * @return list<string>
     */
    public function blockers(StaffPeriod $period, ?User $by): array
    {
        if (!app(KpiPolicy::class)->close($by, $period)) {
            return [(string) __(
                $period->isDraft() && KpiPolicy::holds($by, KpiPolicy::PAYOUT)
                    ? 'staff_kpi.denied.not_over'
                    : 'staff_kpi.denied.close',
            )];
        }
        $out = [];
        $undecided = 0;
        foreach ($this->periods->rows($period) as $row) {
            if ($row->decision !== StaffPeriodRow::PENDING) {
                continue;
            }
            if ($row->userId === $by?->id && ( $row->reward !== null || $row->warn )) {
                $out[] = (string) __('staff_kpi.denied.own_row');
            } elseif ($row->reward !== null || $row->warn || $row->skipReason === StaffPeriodRow::NO_DATA) {
                $undecided++;
            }
        }
        if ($undecided > 0) {
            $out[] = (string) __('staff_kpi.denied.undecided', ['n' => $undecided]);
        }

        return $out;
    }

    /** @throws KpiDenied `close`, `blocked` (the first blocker as its message), `closed` */
    public function close(StaffPeriod $period, User $by): StaffPeriodClosed
    {
        $paid = db()->transaction(function () use ($period, $by): array {
            // Checked under the lock: a decision or recount committed meanwhile is what gets paid.
            $this->periods->lockDraft($period);
            $blockers = $this->blockers($period, $by);
            if ($blockers !== []) {
                throw new KpiDenied('blocked', ['period' => $blockers[0]]);
            }
            $paid = [];
            foreach ($this->periods->rows($period) as $row) {
                if ($row->decision !== StaffPeriodRow::APPROVED || $row->reward === null || (float) $row->reward <= 0) {
                    continue;
                }
                $user = User::findByPK($row->userId);
                if (!$user instanceof User) {
                    continue;
                }
                // Paid under the period's row lock, in the transaction that closes it: a retry finds it closed.
                WalletLedger::apply(
                    $user,
                    (float) $row->reward,
                    BalanceHistory::TYPE_ADMIN,
                    self::SOURCE,
                    (string) __('staff_kpi.ledger', ['ref' => self::sourceRef($period->id, $row->userId)]),
                );
                $paid[$row->userId] = (float) $row->reward;
            }
            $period->status = StaffPeriod::CLOSED;
            $period->closedBy = $by->id;
            $period->closedAt = new DateTimeImmutable();
            $period->saveOrFail();

            return $paid;
        });

        foreach (array_keys($paid) as $userId) {
            $user = User::findByPK($userId);
            if ($user instanceof User) {
                WalletLedger::announce($user);
            }
        }
        $rows = $this->periods->rows($period);
        $warned = array_filter(
            $rows,
            static fn(StaffPeriodRow $r): bool => $r->decision === StaffPeriodRow::APPROVED && $r->warn,
        );
        $event = new StaffPeriodClosed(
            $period->id,
            $period->startsOn,
            $period->endsOn,
            $period->serverId,
            count($rows),
            count(array_filter($rows, static fn(StaffPeriodRow $r): bool => $r->normMet === true)),
            round(array_sum($paid), 2),
            count($warned),
            $by->id,
        );
        app(AuditLogService::class)->record('staff_kpi.period.closed', 'staff_kpi_period', $period->id, [
            'rewards_total' => $event->rewardsTotal,
            'warns' => $event->warns,
        ]);
        Live::forget();
        $this->warn($warned, $period, $by);
        // The period is closed and paid; what follows only tells about it and must not undo it.
        try {
            events()->dispatch($event, StaffPeriodClosed::NAME);
            app(WebhookService::class)->dispatch(StaffPeriodClosed::NAME, $event->payload());
            foreach ($rows as $row) {
                if ($row->decision === StaffPeriodRow::APPROVED || $row->normMet !== null) {
                    Notifications::result($row, $period, $paid[$row->userId] ?? null);
                }
            }
        } catch (Throwable $e) {
            logs()->error('Staff numbers: after closing period ' . $period->id . ': ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }

        return $event;
    }

    /**
     * Approved warnings go to whoever keeps staff warnings, once per (period, account) by the origin: a repeat
     * after a failure gives the same warning. A keeper that fails is logged; the period stays closed.
     *
     * @param array<int, StaffPeriodRow> $rows
     */
    private function warn(array $rows, StaffPeriod $period, User $by): void
    {
        $keepers = app(SurfaceRegistry::class)->providersAs(SurfaceKeys::STAFF_WARNER, StaffWarner::class);
        foreach ($rows as $row) {
            $staff = User::findByPK($row->userId);
            if (!$staff instanceof User) {
                continue;
            }
            foreach ($keepers as $keeper) {
                try {
                    $keeper->warn($staff, Settings::warnReason(), $by, self::warnOrigin($period->id, $row->userId));
                } catch (Throwable $e) {
                    logs()->error(
                        'Staff numbers: a warning of period ' . $period->id . ' was not recorded: ' . $e->getMessage(),
                        [
                            'exception' => $e,
                        ],
                    );
                }
            }
        }
    }

    public static function warnOrigin(int $periodId, int $userId): string
    {
        return "staff_kpi:{$periodId}:{$userId}";
    }
}
