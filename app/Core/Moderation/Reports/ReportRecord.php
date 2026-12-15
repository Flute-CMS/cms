<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Reports;

use Flute\Core\Database\Entities\ContentReport;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Contracts\ReportableSubject;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\Restrictions\RestrictionForm;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\ModerationAction;
use Flute\Core\Moderation\Values\SubjectSnapshot;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Values\Field;
use Throwable;

/**
 * One reported object opened by a moderator: the object as its module shows it now, the
 * copy taken when it was reported, who reported it and why, and what may be decided.
 */
final class ReportRecord
{
    /** Different people reporting one object before the staff is told it is urgent. */
    public static function urgentReporters(): int
    {
        return max(2, (int) config('moderation.report_urgent_reporters', 3));
    }

    public const KEEP = 'none';

    private const SHOWN = 20;

    public function __construct(
        private readonly ContentReports $reports,
        private readonly ReportableRegistry $registry,
        private readonly UserLookup $lookup,
        private readonly RestrictionForm $form,
    ) {
    }

    /** Null when the object is gone; {@see ContentReports::sweep()} closes its reports. */
    public function of(ContentReport $lead, Actor $actor): ?InboxItem
    {
        $subject = $this->registry->get($lead->subjectType);
        $snapshot = null;
        if ($subject !== null) {
            $snapshot = $subject->snapshot($lead->subjectId);
            if (!$snapshot instanceof SubjectSnapshot) {
                return null;
            }
        }

        $open = ContentReport::query()
            ->where('subjectType', $lead->subjectType)
            ->where('subjectId', $lead->subjectId)
            ->where('status', ContentReport::OPEN)
            ->orderBy('id', 'ASC')
            ->limit(self::SHOWN)
            ->fetchAll();
        $ownerId = $snapshot->ownerId ?? $lead->subjectOwnerId;
        $users = $this->lookup->users([$ownerId, ...array_column($open, 'reporterId')]);
        $players = $this->lookup->playerIds([$ownerId, ...array_column($open, 'reporterId')]);
        $owner = $users[$ownerId] ?? null;
        $labels = $this->reports->reasons();

        $reasons = [];
        $evidence = [];
        $stored = (string) $lead->subjectPreview;
        $now = mb_substr((string) ( $snapshot->preview ?? $stored ), 0, SubjectSnapshot::MAX_PREVIEW);
        $markdown = $snapshot->markdown ?? false;
        if ($stored !== '' && $stored !== $now) {
            $evidence[] = Evidence::quote(
                $stored,
                __('moderation.evidence.reported_copy'),
                $lead->createdAt,
                markdown: $markdown,
            );
        }
        $oldest = $lead->createdAt;
        foreach ($open as $report) {
            $oldest = min($oldest, $report->createdAt);
            $reason = __($labels[$report->reasonCode] ?? $report->reasonCode);
            $reasons[$reason] = ( $reasons[$reason] ?? 0 ) + 1;
            $evidence[] = Evidence::quote(
                $report->comment ?? $reason,
                isset($users[$report->reporterId]) ? (string) $users[$report->reporterId]->name : null,
                $report->createdAt,
                $players[$report->reporterId] ?? null,
            );
        }

        $kind = $subject === null ? $lead->subjectType : __($subject->label());
        $facts = [
            ['label' => __('moderation.facts.kind'), 'value' => $kind],
            [
                'label' => __('moderation.facts.reasons'),
                'value' => implode(', ', array_map(
                    static fn(string $reason, int $times): string => $times > 1 ? $reason . ' × ' . $times : $reason,
                    array_keys($reasons),
                    $reasons,
                )),
            ],
            ['label' => __('moderation.facts.reporters'), 'value' => (string) count($open)],
        ];
        if ($owner instanceof User) {
            $facts[] = ['label' => __('moderation.facts.author'), 'value' => (string) $owner->name];
            $facts[] = [
                'label' => __('moderation.facts.past_restrictions'),
                'value' => (string) WriteRestriction::query()->where('userId', $owner->id)->count(),
            ];
        }

        $first = $users[$lead->reporterId] ?? null;
        $stored = $snapshot->title ?? $lead->subjectTitle;
        $title = $subject !== null && ReportsQueue::namesKind($stored, $subject->label())
            ? $kind
            : (string) ( $stored ?? $kind );

        return new InboxItem(
            (string) $lead->id,
            $title,
            $first instanceof User ? (string) $first->name : null,
            // A title that only names the kind is not repeated under itself.
            ( $title === $kind ? '' : $kind . ' · ' ) . mb_strtolower(implode(', ', array_keys($reasons))),
            $snapshot === null ? null : Evidence::safeUrl($snapshot->url),
            $oldest,
            urgent: count($open) >= self::urgentReporters(),
            actions: $this->actions($lead, $subject, $owner, $actor),
            body: $now,
            facts: $facts,
            playerId: $players[$ownerId] ?? null,
            dueAt: ReportsQueue::dueAt($oldest),
            evidence: $evidence,
            markdown: $markdown,
            userId: $owner?->id,
        );
    }

    /**
     * What the module allows this moderator over the object, cleaned.
     *
     * @return list<ModerationAction>
     */
    public static function subjectActions(?ReportableSubject $subject, string $id, User $moderator): array
    {
        try {
            $actions = $subject === null ? [] : $subject->actions($id, $moderator);
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(
            $actions,
            static fn(mixed $action): bool => $action instanceof ModerationAction && $action->usable(),
        ));
    }

    /** @return list<QuickAction> the main decision first */
    private function actions(ContentReport $lead, ?ReportableSubject $subject, ?User $owner, Actor $actor): array
    {
        $moderator = $actor->user();
        if ($moderator === null || !$actor->can(WriteRestrictions::PERMISSION)) {
            return [];
        }

        $own = self::subjectActions($subject, $lead->subjectId, $moderator);
        $actions = [];
        foreach ($own as $action) {
            $actions[] = new QuickAction(
                ReportsQueue::SUBJECT . $action->key,
                $action->label,
                $action->icon,
                $action->danger ? 'danger' : 'default',
                __('moderation.confirm.subject', ['action' => __($action->label)]),
                bulk: !$action->danger,
                confirmText: 'moderation.confirm.subject_text',
            );
        }

        if ($owner instanceof User && WriteRestrictions::outranks($moderator, $owner)) {
            $options = [];
            foreach ($own as $action) {
                $options[$action->key] = $action->label;
            }
            $actions[] = new QuickAction(
                ReportsQueue::PUNISH,
                $own === [] ? 'moderation.actions.restrict_author' : 'moderation.actions.act_and_restrict',
                'tb.outline.message-off',
                'danger',
                fields: [
                    ...(
                        $own === []
                            ? []
                            : [new Field(
                                'object',
                                'moderation.form.object',
                                Field::SEGMENT,
                                true,
                                array_key_first($options),
                                $options + [self::KEEP => 'moderation.form.object_keep'],
                            )]
                    ),
                    ...$this->form->fields($subject?->scope() ?? WriteRestriction::ANY_SCOPE),
                ],
            );
        }
        $actions[] = ReportsQueue::rejectAction();

        return $actions;
    }
}
