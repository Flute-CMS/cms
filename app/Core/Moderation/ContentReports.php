<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\ContentReport;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\Contracts\ChecksVisibility;
use Flute\Core\Moderation\Events\ContentReported;
use Flute\Core\Moderation\Events\ContentReportResolved;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Reports\ReportRecord;
use Flute\Core\Moderation\Reports\ReportsQueue;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\SubjectSnapshot;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Reports of signed-in users on site objects: filing one and closing every open report on
 * an object with a single decision. One person reports one object once, for good.
 */
final class ContentReports
{
    public const OTHER = 'other';

    public const MAX_COMMENT = 1000;

    /** Why an object is reported: a fixed list, the same for every kind of object. */
    private const REASONS = ['spam', 'abuse', 'nsfw', 'cheating', 'fraud', self::OTHER];

    private const TABLE = 'content_reports';

    private const SWEEP = 200;

    public function __construct(
        private readonly ReportableRegistry $registry,
        private readonly WriteRestrictions $restrictions,
        private readonly InboxAnnouncer $announcer,
        private readonly AuditLogService $audit,
    ) {
    }

    /** @return array<string, string> code => label key */
    public function reasons(): array
    {
        $reasons = [];
        foreach (self::REASONS as $code) {
            $reasons[$code] = 'moderation.reasons.' . $code;
        }

        return $reasons;
    }

    public function existing(int $reporterId, string $type, string $subjectId): ?ContentReport
    {
        return ContentReport::query()
            ->where('reporterId', $reporterId)
            ->where('subjectType', $type)
            ->where('subjectId', $subjectId)
            ->fetchOne();
    }

    /**
     * A repeated report of the same person on the same object answers the one already
     * stored, whatever its state, and changes nothing.
     *
     * @throws ModerationDenied `type`, `reason`, `comment` (required for "other"), `gone`,
     *     `own` (their own object) or `restricted` (the reporter may not write anywhere)
     */
    public function file(
        User $reporter,
        string $type,
        string $subjectId,
        string $reasonCode,
        ?string $comment = null,
    ): ContentReport {
        $subject = $this->registry->get($type);
        $subjectId = trim($subjectId);
        $comment = trim((string) $comment);
        if ($subject === null || $subjectId === '' || strlen($subjectId) > 64) {
            throw new ModerationDenied('type');
        }
        if (!in_array($reasonCode, self::REASONS, true)) {
            throw new ModerationDenied('reason');
        }
        if ($reasonCode === self::OTHER && $comment === '' || mb_strlen($comment) > self::MAX_COMMENT) {
            throw new ModerationDenied('comment');
        }

        $existing = $this->existing($reporter->id, $type, $subjectId);
        if ($existing !== null) {
            return $existing;
        }

        $snapshot = $subject->snapshot($subjectId);
        if (
            !$snapshot instanceof SubjectSnapshot
            || $subject instanceof ChecksVisibility && !$subject->visibleTo($reporter, $subjectId)
        ) {
            throw new ModerationDenied('gone');
        }
        if ($snapshot->ownerId === $reporter->id) {
            throw new ModerationDenied('own');
        }
        if ($this->restrictions->isRestricted($reporter, WriteRestriction::ANY_SCOPE)) {
            throw new ModerationDenied('restricted');
        }

        $before = $this->open($type, $subjectId);

        try {
            db()
                ->insert(self::TABLE)
                ->values([
                    'reporter_id' => $reporter->id,
                    'subject_type' => $type,
                    'subject_id' => $subjectId,
                    'subject_owner_id' => $snapshot->ownerId,
                    'subject_title' => mb_substr($snapshot->title, 0, 255),
                    'subject_preview' => mb_substr($snapshot->preview, 0, SubjectSnapshot::MAX_PREVIEW),
                    'reason_code' => $reasonCode,
                    'comment' => $comment === '' ? null : $comment,
                    'status' => ContentReport::OPEN,
                    'created_at' => new DateTimeImmutable(),
                ])
                ->run();
        } catch (ConstrainException) {
            // The same person sent it twice at once: the unique index kept one.
            return $this->existing($reporter->id, $type, $subjectId) ?? throw new ModerationDenied('type');
        }

        $report = $this->existing($reporter->id, $type, $subjectId) ?? throw new ModerationDenied('type');
        self::after(static fn() => events()->dispatch(
            new ContentReported($report->id, $type, $subjectId, $reporter->id, $reasonCode),
            ContentReported::NAME,
        ));
        // Told once when the record appears and once more when it turns urgent.
        $urgent = ( count($before) + 1 ) === ReportRecord::urgentReporters();
        if ($before === [] || $urgent) {
            $this->announcer->announce(
                ReportsQueue::KEY,
                new InboxItem(
                    (string) ( $before[0]['id'] ?? $report->id ),
                    $snapshot->title,
                    (string) $reporter->name,
                    __($subject->label()),
                    at: $report->createdAt,
                    urgent: $urgent,
                ),
                exclude: [$snapshot->ownerId],
            );
        } else {
            InboxTally::invalidate();
        }

        return $report;
    }

    /**
     * Closes every open report on the object of `$report` with one decision and tells the
     * reporters once.
     *
     * @param ?User $moderator null = the system (the object is gone)
     * @param string $status {@see ContentReport::RESOLVED} (the reports were right) or {@see ContentReport::REJECTED}
     * @return int how many reports were closed
     */
    public function resolve(ContentReport $report, ?User $moderator, string $status, string $resolution = ''): int
    {
        if (!in_array($status, [ContentReport::RESOLVED, ContentReport::REJECTED], true)) {
            throw new ModerationDenied('status');
        }

        $open = $this->open($report->subjectType, $report->subjectId);
        if ($open === []) {
            return 0;
        }

        $resolution = trim($resolution);
        $closed = [
            'status' => $status,
            'resolved_by' => $moderator?->id,
            'resolved_at' => new DateTimeImmutable(),
            'resolution' => $resolution === '' ? null : mb_substr($resolution, 0, 255),
        ];
        db()
            ->update(self::TABLE, $closed)
            ->where('id', 'IN', new Parameter(array_column($open, 'id')))
            ->where('status', ContentReport::OPEN)
            ->run();
        // The rows were written past the ORM: keep the loaded one true for the rest of the request.
        $report->status = $status;
        $report->resolvedBy = $closed['resolved_by'];
        $report->resolvedAt = $closed['resolved_at'];
        $report->resolution = $closed['resolution'];

        $this->audit->record(
            'moderation.report.resolved',
            'content_report',
            $report->id,
            [
                'subject' => $report->subjectType . ':' . $report->subjectId,
                'status' => $status,
                'resolution' => $resolution,
                'reports' => count($open),
            ],
            $moderator,
        );
        self::after(static fn() => InboxTally::invalidate());
        self::after(static fn() => events()->dispatch(
            new ContentReportResolved(
                $report->id,
                $report->subjectType,
                $report->subjectId,
                $report->subjectOwnerId,
                $status,
                $moderator?->id,
            ),
            ContentReportResolved::NAME,
        ));
        if ($moderator !== null) {
            self::after(static fn() => self::notify($report, array_column($open, 'reporter_id'), $status, $resolution));
        }

        return count($open);
    }

    /**
     * Cron: open reports on an object its module no longer has are closed as `subject_removed`.
     *
     * @return int how many reports were closed
     */
    public function sweep(): int
    {
        // ponytail: looks at the SWEEP longest-waiting objects a run; page by id if the queue outgrows it.
        $leads = db()
            ->select()
            ->from(self::TABLE)
            ->columns([new Fragment('MIN(id) AS lead_id')])
            ->where('status', ContentReport::OPEN)
            ->groupBy('subject_type')
            ->groupBy('subject_id')
            ->orderBy(new Fragment('MIN(id)'), 'ASC')
            ->limit(self::SWEEP)
            ->fetchAll();
        if ($leads === []) {
            return 0;
        }

        $closed = 0;
        foreach (ContentReport::query()
            ->where('id', 'IN', new Parameter(array_map(intval(...), array_column($leads, 'lead_id'))))
            ->fetchAll() as $lead) {
            try {
                $subject = $this->registry->get($lead->subjectType);
                if ($subject !== null && $subject->snapshot($lead->subjectId) === null) {
                    $closed += $this->resolve($lead, null, ContentReport::RESOLVED, 'subject_removed');
                }
            } catch (Throwable $e) {
                logs()->warning('moderation.reports.sweep: ' . $e->getMessage());
            }
        }

        return $closed;
    }

    /** @return list<array{id: int, reporter_id: int}> open reports on one object, oldest first */
    private function open(string $type, string $subjectId): array
    {
        $rows = db()
            ->select('id', 'reporter_id')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', $subjectId)
            ->where('status', ContentReport::OPEN)
            ->orderBy('id', 'ASC')
            ->fetchAll();

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'reporter_id' => (int) $row['reporter_id'],
        ], array_values($rows));
    }

    /** @param list<int> $reporterIds */
    private static function notify(ContentReport $report, array $reporterIds, string $status, string $resolution): void
    {
        // Written from the moderator's request: each is told in the language of their own account.
        foreach (UserLookup::byLocale($reporterIds) as $locale => $group) {
            notification()->createTextNotificationsForUserIds(
                $group,
                __('moderation.notify.report_' . $status . '_title', [], $locale),
                trim(
                    __('moderation.notify.report_' . $status, ['title' => (string) $report->subjectTitle], $locale)
                        . ( $resolution === '' ? '' : ' ' . $resolution ),
                ),
                'sl.linear.flag',
            );
        }
    }

    /** A listener or a notification must never undo what is already stored. */
    private static function after(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            logs()->warning('Content report follow-up failed: ' . $e->getMessage());
        }
    }
}
