<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Reports;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use DateTimeImmutable;
use Flute\Core\Database\Entities\ContentReport;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Contracts\CountsOverdue;
use Flute\Core\Moderation\Contracts\FindsByPlayer;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Values\Field;

/**
 * Reported objects waiting for a decision, one record per object. Pages read stored copies; a module is asked only when a record opens.
 */
final class ReportsQueue implements InboxSource, CountsOverdue, FindsByPlayer, HasIcon
{
    public const KEY = 'moderation.reports';

    public const REJECT = 'reject';
    public const PUNISH = 'punish';
    public const SUBJECT = 'subject_';

    private const TABLE = 'content_reports';

    /** Other records about one author, shown beside a record: never more than this. */
    private const ABOUT_ONE = 100;

    private const ALL = 'all';

    public function __construct(
        private readonly ContentReports $reports,
        private readonly ReportableRegistry $registry,
        private readonly UserLookup $lookup,
        private readonly ReportRecord $record,
        private readonly ReportDecisions $decisions,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'moderation.queues.reports';
    }

    public function icon(): string
    {
        return 'sl.linear.flag';
    }

    public function permission(): string
    {
        return WriteRestrictions::VIEW_PERMISSION;
    }

    public function count(Actor $actor): int
    {
        return $this->total($this->grouped());
    }

    public function overdue(Actor $actor): int
    {
        $term = max(1, (int) config('moderation.report_due_hours', 24));

        return $this->total($this->grouped()->having(
            new Fragment('MIN(created_at)'),
            '<',
            ElapsedTime::shift(new DateTimeImmutable(), -$term * 3600),
        ));
    }

    public function filters(Actor $actor): array
    {
        $types = [];
        foreach ($this->registry->all() as $type => $subject) {
            $types[$type] = __($subject->label());
        }

        return [
            ...(
                count($types) > 1
                    ? [new InboxFilter(
                        'type',
                        'moderation.filters.type',
                        options: [
                            self::ALL => __('moderation.filters.any_type'),
                        ] + $types,
                        default: self::ALL,
                    )]
                    : []
            ),
            new InboxFilter(
                'reason',
                'moderation.filters.reason',
                options: [
                    self::ALL => __('moderation.filters.any_reason'),
                ] + array_map(__(...), $this->reports->reasons()),
                default: self::ALL,
            ),
        ];
    }

    public function page(InboxQuery $query): InboxPage
    {
        $grouped = $this->grouped($query->filter('type'), $query->filter('reason'), $query->search);
        $exclude = array_values(array_filter(array_map(intval(...), $query->exclude)));
        if ($exclude !== []) {
            $grouped->having(new Fragment('MIN(id)'), 'NOT IN', new Parameter($exclude));
        }
        $total = $this->total($grouped);
        $shown = self::read($grouped->limit($query->perPage)->offset($query->offset()));

        return new InboxPage(
            $this->listed($shown, $query->actor),
            $total,
            ( $query->offset() + count($shown) ) < $total,
        );
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        $lead = ctype_digit($id) ? ContentReport::findByPK((int) $id) : null;

        return $lead instanceof ContentReport && $lead->status === ContentReport::OPEN
            ? $this->record->of($lead, $actor)
            : null;
    }

    public function forPlayer(int $playerId, Actor $actor): array
    {
        $player = Player::findByPK($playerId);
        $owner = $player instanceof Player ? PlayerService::linkedUser($player) : null;

        return (
            $owner === null
                ? []
                : $this->listed(self::read($this->grouped(ownerId: $owner->id)->limit(self::ABOUT_ONE)), $actor)
        );
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        $lead = ContentReport::findByPK((int) $item->id);
        $moderator = $actor->user();
        if (
            !$lead instanceof ContentReport
            || $lead->status !== ContentReport::OPEN
            || $moderator === null
            || !$actor->can(WriteRestrictions::PERMISSION)
        ) {
            throw new InboxDenied('The report is closed or not this actor\'s to decide.');
        }

        return $this->decisions->run($lead, $action, $moderator, $request);
    }

    /**
     * A stored title that only names the kind, in whatever site language it was copied in:
     * it is shown as the kind in the viewer's language.
     */
    public static function namesKind(?string $title, string $label): bool
    {
        if ($title === null || $title === '') {
            return true;
        }
        foreach ((array) config('lang.available', []) as $locale) {
            if (mb_strtolower($title) === mb_strtolower(__($label, [], (string) $locale))) {
                return true;
            }
        }

        return false;
    }

    public static function dueAt(DateTimeImmutable $oldest): DateTimeImmutable
    {
        return ElapsedTime::shift($oldest, max(1, (int) config('moderation.report_due_hours', 24)) * 3600);
    }

    /**
     * The one decision a selection may take. A list row offers it without the note, so a
     * table that posts at once can run it; the opened record asks for the note.
     */
    public static function rejectAction(bool $withNote = true): QuickAction
    {
        return new QuickAction(
            self::REJECT,
            'moderation.actions.reject',
            'sl.linear.close-circle',
            confirm: $withNote ? null : 'moderation.confirm.reject',
            fields: $withNote
                ? [new Field(
                    'note',
                    'moderation.form.reject_note',
                    max: 255,
                    description: 'moderation.form.reject_note_hint',
                )]
                : [],
            bulk: true,
            confirmText: $withNote ? null : 'moderation.confirm.reject_text',
        );
    }

    private function grouped(
        ?string $type = null,
        ?string $reason = null,
        string $search = '',
        ?int $ownerId = null,
    ): SelectQuery {
        $select = db()->select()->from(self::TABLE)->where('status', ContentReport::OPEN);
        if ($type !== null && $type !== self::ALL) {
            $select->where('subject_type', $type);
        }
        if ($reason !== null && $reason !== self::ALL) {
            $select->where('reason_code', $reason);
        }
        if ($ownerId !== null) {
            $select->where('subject_owner_id', $ownerId);
        }
        if (trim($search) !== '') {
            $like = '%' . addcslashes(trim($search), '%_\\') . '%';
            $select->where(
                static fn($where) => $where->where('subject_title', 'like', $like)->orWhere(
                    'subject_preview',
                    'like',
                    $like,
                ),
            );
        }

        return $select->groupBy('subject_type')->groupBy('subject_id');
    }

    private function total(SelectQuery $grouped): int
    {
        return db()
            ->select()
            ->from(self::TABLE)
            ->where('id', 'IN', ( clone $grouped )->columns(new Fragment('MIN(id)')))
            ->count();
    }

    /**
     * @return list<array{lead: int, reporters: int, oldest: DateTimeImmutable}>
     */
    private static function read(SelectQuery $grouped): array
    {
        $groups = [];
        $rows = $grouped
            ->columns([
                new Fragment('MIN(id) AS lead_id'),
                new Fragment('COUNT(*) AS reporters'),
                new Fragment('MIN(created_at) AS oldest'),
            ])
            ->orderBy(new Fragment('MIN(id)'), 'ASC')
            ->fetchAll();
        foreach ($rows as $row) {
            $groups[] = [
                'lead' => (int) $row['lead_id'],
                'reporters' => (int) $row['reporters'],
                'oldest' => ( new DateTimeImmutable('@' . PresenceLedger::ts($row['oldest'])) )->setTimezone(
                    PresenceLedger::siteZone(),
                ),
            ];
        }

        return $groups;
    }

    /**
     * @param list<array{lead: int, reporters: int, oldest: DateTimeImmutable}> $groups
     * @return list<InboxItem>
     */
    private function listed(array $groups, Actor $actor): array
    {
        if ($groups === []) {
            return [];
        }

        $leads = [];
        foreach (ContentReport::query()
            ->where('id', 'IN', new Parameter(array_column($groups, 'lead')))
            ->fetchAll() as $lead) {
            $leads[$lead->id] = $lead;
        }
        $users = $this->lookup->users([
            ...array_column($leads, 'reporterId'),
            ...array_column($leads, 'subjectOwnerId'),
        ]);
        $players = $this->lookup->playerIds(array_column($leads, 'subjectOwnerId'));
        $reasons = $this->reports->reasons();
        $mayDecide = $actor->can(WriteRestrictions::PERMISSION);

        $items = [];
        foreach ($groups as $group) {
            $lead = $leads[$group['lead']] ?? null;
            if ($lead === null) {
                continue;
            }
            $subject = $this->registry->get($lead->subjectType);
            $kind = $subject === null ? $lead->subjectType : __($subject->label());
            $reporter = isset($users[$lead->reporterId]) ? (string) $users[$lead->reporterId]->name : '';
            $title = $subject !== null && self::namesKind($lead->subjectTitle, $subject->label())
                ? $kind
                : (string) ( $lead->subjectTitle ?? $kind );
            $reason = (string) __($reasons[$lead->reasonCode] ?? $lead->reasonCode);
            $items[] = new InboxItem(
                (string) $lead->id,
                $title,
                $group['reporters'] > 1
                    ? __('moderation.item.reporters', ['name' => $reporter, 'more' => $group['reporters'] - 1])
                    : $reporter,
                // A title that only names the kind is not repeated under itself.
                mb_strtolower($title) === mb_strtolower($kind) ? $reason : $kind . ' · ' . mb_strtolower($reason),
                at: $group['oldest'],
                urgent: $group['reporters'] >= ReportRecord::urgentReporters(),
                actions: $mayDecide ? [self::rejectAction(false)] : [],
                body: $lead->subjectPreview,
                playerId: $players[$lead->subjectOwnerId] ?? null,
                dueAt: self::dueAt($group['oldest']),
            );
        }

        return $items;
    }
}
