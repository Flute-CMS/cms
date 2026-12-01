<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Services\AuditLogService;

/** Periods by the site's calendar: drafts made and recounted; the decisions on rows. */
final class Periods
{
    public function __construct(
        private readonly Calculator $calculator,
    ) {
    }

    /** @return array{0: string, 1: string} the first and the last day of the period holding `$at` */
    public static function window(?DateTimeImmutable $at = null): array
    {
        $day = ($at ?? new DateTimeImmutable())->setTimezone(self::zone())->setTime(0, 0);
        if (Settings::monthly()) {
            $startDay = Settings::int('month_start', 1, 1, 28);
            $start = $day->setDate((int) $day->format('Y'), (int) $day->format('n'), $startDay);
            if ($start > $day) {
                $start = $start->modify('-1 month');
            }
            $end = $start->modify('+1 month -1 day');
        } else {
            $back = ( (int) $day->format('N') - Settings::int('week_start', 1, 1, 7) + 7 ) % 7;
            $start = $day->modify("-{$back} days");
            $end = $start->modify('+6 days');
        }

        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /** @return array{0: string, 1: string} the period that ended last */
    public static function previous(?DateTimeImmutable $at = null): array
    {
        [$start] = self::window($at);

        return self::window(( new DateTimeImmutable($start . ' 12:00', self::zone()) )->modify('-1 day'));
    }

    /** @return array{0: DateTimeImmutable, 1: DateTimeImmutable} `[from, to)` of site days, inclusive of the last */
    public static function bounds(string $first, string $last): array
    {
        $from = new DateTimeImmutable($first . ' 00:00:00', self::zone());

        return [$from, ( new DateTimeImmutable($last . ' 00:00:00', self::zone()) )->modify('+1 day')];
    }

    /** The share of the running period's days that are over, 0–1: the running day is not in the numbers either. */
    public static function elapsed(?DateTimeImmutable $at = null): float
    {
        [$from, $to] = self::bounds(...self::window($at));
        $today = ($at ?? new DateTimeImmutable())->setTimezone(self::zone())->setTime(0, 0);

        return (float) $from->diff($today)->days / max(1, $from->diff($to)->days);
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone((string) config('app.timezone', 'UTC'));
    }

    public function find(int $id): ?StaffPeriod
    {
        return $id > 0 ? StaffPeriod::findByPK($id) : null;
    }

    /** @return list<StaffPeriod> newest first */
    public function list(int $limit = 100): array
    {
        return array_values(
            StaffPeriod::query()->orderBy('starts_on', 'DESC')->orderBy('server_id')->limit($limit)->fetchAll(),
        );
    }

    /** @return list<StaffPeriodRow> */
    public function rows(StaffPeriod $period): array
    {
        return array_values(StaffPeriodRow::query()->where('period_id', $period->id)->orderBy('id')->fetchAll());
    }

    /**
     * A draft for days already over. The same days twice give the same period; an empty roster gives none.
     *
     * @throws KpiDenied `not_over` for days that have not ended, `days` for a reversed interval, `overlap` for days
     *                    another period of this server already pays
     */
    public function create(string $first, string $last, int $serverId = 0, ?int $actorId = null): ?StaffPeriod
    {
        if ($first > $last || !self::isDay($first) || !self::isDay($last)) {
            throw new KpiDenied('days');
        }
        if ($last >= ( new DateTimeImmutable('now', self::zone()) )->format('Y-m-d')) {
            throw new KpiDenied('not_over');
        }
        $existing = StaffPeriod::findOne(['startsOn' => $first, 'endsOn' => $last, 'serverId' => $serverId]);
        if ($existing !== null) {
            return $existing;
        }
        $overlap = StaffPeriod::query()
            ->where('server_id', $serverId)
            ->where('starts_on', '<=', $last)
            ->where('ends_on', '>=', $first)
            ->count();
        if ($overlap > 0) {
            throw new KpiDenied('overlap');
        }
        [$from, $to] = self::bounds($first, $last);
        $rows = $this->calculator->rows($from, $to, $serverId);
        if ($rows === []) {
            return null;
        }

        try {
            $period = db()->transaction(function () use ($first, $last, $serverId, $rows): StaffPeriod {
                $period = new StaffPeriod();
                $period->startsOn = $first;
                $period->endsOn = $last;
                $period->serverId = $serverId;
                $period->computedAt = new DateTimeImmutable();
                $period->saveOrFail();
                $this->store($period, $rows);

                return $period;
            });
        } catch (ConstrainException) {
            // Made meanwhile by the daily task or a second click: that one stands.
            return StaffPeriod::findOne(['startsOn' => $first, 'endsOn' => $last, 'serverId' => $serverId]);
        }
        app(AuditLogService::class)->record('staff_kpi.period.created', 'staff_kpi_period', $period->id, [
            'days' => $first . '…' . $last,
            'server' => $serverId,
            'rows' => count($rows),
            'by' => $actorId,
        ]);
        Live::forget();

        return $period;
    }

    /**
     * Counts a draft again from the source data; a decision survives only while the norm's verdict stays the same.
     *
     * @throws KpiDenied `closed`
     */
    public function recompute(StaffPeriod $period, ?int $actorId = null): StaffPeriod
    {
        [$from, $to] = self::bounds($period->startsOn, $period->endsOn);
        $rows = $this->calculator->rows($from, $to, $period->serverId);
        db()->transaction(function () use ($period, $rows): void {
            $this->lockDraft($period);
            $this->store($period, $rows);
            $period->computedAt = new DateTimeImmutable();
            $period->saveOrFail();
        });
        app(AuditLogService::class)->record('staff_kpi.period.recomputed', 'staff_kpi_period', $period->id, [
            'rows' => count($rows),
            'by' => $actorId,
        ]);
        Live::forget();

        return $period;
    }

    /**
     * A person's decision on a row: approve (with bonus and warning) or skip, plus a comment.
     * The bonus never goes above the norm's.
     *
     * @throws KpiDenied `closed`, `reward`
     */
    public function decide(
        StaffPeriodRow $row,
        string $decision,
        ?string $reward,
        ?bool $warn,
        ?string $comment,
        int $actorId,
    ): StaffPeriodRow {
        if (!in_array($decision, StaffPeriodRow::DECISIONS, true)) {
            throw new KpiDenied('decision');
        }
        $before = self::rowState($row);
        db()->transaction(function () use ($row, $decision, $reward, $warn, $comment, $actorId): void {
            $period = StaffPeriod::findByPK($row->periodId);
            if (!$period instanceof StaffPeriod) {
                throw new KpiDenied('closed');
            }
            $this->lockDraft($period);
            if ($reward !== null) {
                $amount = trim(str_replace(',', '.', $reward));
                $fresh = db()
                    ->select('norm')
                    ->from('staff_period_rows')
                    ->where('id', $row->id)
                    ->forUpdate()
                    ->run()
                    ->fetch();
                $norm = is_array($fresh) ? json_decode((string) ( $fresh['norm'] ?? '' ), true) : null;
                $ceiling = (float) ( is_array($norm) ? $norm['reward'] ?? 0 : 0 );
                if ($amount !== '' && ( !is_numeric($amount) || (float) $amount < 0 || (float) $amount > $ceiling )) {
                    throw new KpiDenied('reward', ['reward' => (string) __('staff_kpi.denied.reward', [
                        'max' => number_format($ceiling, 2, '.', ''),
                    ])]);
                }
                $row->reward = $amount === '' || (float) $amount === 0.0 ? null : round((float) $amount, 2);
            }
            if ($warn !== null) {
                $row->warn = $warn;
            }
            if ($comment !== null) {
                $comment = trim($comment);
                $row->comment = $comment === '' ? null : mb_substr($comment, 0, 255);
            }
            $row->decision = $decision;
            $row->decidedBy = $decision === StaffPeriodRow::PENDING ? null : $actorId;
            $row->saveOrFail();
        });
        app(AuditLogService::class)->record('staff_kpi.row.decided', 'staff_kpi_row', $row->id, [
            'before' => $before,
            'after' => self::rowState($row),
        ]);

        return $row;
    }

    /** @return array{decision: string, reward: ?float, warn: bool, comment: ?string} */
    public static function rowState(StaffPeriodRow $row): array
    {
        return [
            'decision' => $row->decision,
            'reward' => $row->reward,
            'warn' => $row->warn,
            'comment' => $row->comment,
        ];
    }

    /** Re-read under a row lock; a closed period refuses any change. */
    public function lockDraft(StaffPeriod $period): void
    {
        $row = db()->select('status')->from('staff_periods')->where('id', $period->id)->forUpdate()->run()->fetch();
        if (!is_array($row) || $row['status'] !== StaffPeriod::DRAFT) {
            throw new KpiDenied('closed');
        }
    }

    /** @param array<int, array<string, mixed>> $rows from the calculator, by account */
    private function store(StaffPeriod $period, array $rows): void
    {
        $kept = [];
        foreach (StaffPeriodRow::query()->where('period_id', $period->id)->fetchAll() as $row) {
            $kept[$row->userId] = $row;
        }
        foreach ($rows as $userId => $data) {
            $row = $kept[$userId] ?? null;
            unset($kept[$userId]);
            $fresh = $row === null;
            $row ??= new StaffPeriodRow();
            $verdictMoved = $fresh || $row->normMet !== $data['met'] || $row->skipReason !== $data['skip'];
            $row->periodId = $period->id;
            $row->userId = $userId;
            $row->playerId = $data['player'];
            $row->groupKey = $data['group'];
            $row->values = $data['values'];
            $row->norm = $data['norm'];
            $row->normMet = $data['met'];
            $row->skipReason = $data['skip'];
            if ($verdictMoved) {
                $row->reward = $data['reward'];
                $row->warn = $data['warn'];
                $row->decision = StaffPeriodRow::PENDING;
                $row->decidedBy = null;
            } elseif ($row->reward !== null && $row->reward > (float) ( $data['norm']['reward'] ?? 0 )) {
                // The norm's ceiling went down since: the kept bonus may not stay above it.
                $row->reward = $data['reward'];
            }
            $row->saveOrFail();
        }
        // Gone from the roster since the last count (a role taken back and the record of it lost).
        foreach ($kept as $row) {
            $row->delete();
        }
    }

    private static function isDay(string $day): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $date !== false && $date->format('Y-m-d') === $day;
    }
}
