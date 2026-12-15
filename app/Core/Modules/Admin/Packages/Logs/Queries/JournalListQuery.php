<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Queries;

use DateTimeImmutable;
use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Logs\Support\PublishedFrames;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Database\Entities\User;
use Flute\Core\Journal\JournalFeed;
use Flute\Core\Journal\Values\JournalEntry;
use Flute\Core\Journal\Values\JournalQuery;
use Throwable;

/**
 * Read model for the unified Journal table. One source is active at a time; the feed enforces the view_all scope.
 *
 * @phpstan-import-type NavGroup from ProductShell
 */
final class JournalListQuery
{
    /** Toolbar period filter: value => days back. */
    private const PERIODS = ['today' => 0, '7d' => 7, '30d' => 30];

    /** @var list<NavGroup>|null */
    private ?array $navigation = null;

    public function __construct(
        private readonly JournalFeed $feed,
    ) {
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $filters = $state->filters();
        $source = trim((string) ( $filters['source'] ?? '' )) ?: $this->feed->defaultSource();

        $actor = (string) ( $filters['actor'] ?? '' );

        $query = new JournalQuery(
            source: $source,
            actorId: ctype_digit($actor) ? (int) $actor : null,
            search: $state->hasSearch() ? $state->search() : null,
            dateFrom: self::periodStart((string) ( $filters['period'] ?? '' )),
            page: $state->page(),
            perPage: $state->perPage(),
            filters: [
                'entity' => (string) ( $filters['entity'] ?? '' ),
                'entity_id' => (string) ( $filters['entity_id'] ?? '' ),
                'event' => (string) ( $filters['event'] ?? '' ),
            ],
        );

        $canViewAll = function_exists('user') && user()->can('admin.journal.view_all');
        $viewerId = function_exists('user') ? user()->getCurrentUser()?->id : null;

        $page = $this->feed->page($query, $canViewAll, $viewerId);

        $rows = [];
        foreach ($page->entries as $entry) {
            $rows[] = $this->toRow($entry);
        }

        return ['rows' => $rows, 'total' => $page->total];
    }

    /**
     * Actors that actually appear in the journal, for the toolbar filter.
     * Only the audit table stores an actor id, so the picker reads it directly, capped, rather than widening the source contract.
     * @return array<int, string> id => name
     */
    public function actorOptions(int $limit = 50): array
    {
        try {
            $ids = app(DatabaseManager::class)
                ->getDbal()
                ->database()
                ->select('actor_id')
                ->distinct()
                ->from('audit_logs')
                ->where('actor_id', '!=', null)
                ->limit($limit)
                ->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $ids = array_values(array_filter(array_map(static fn(array $r): int => (int) $r['actor_id'], $ids)));
        if ($ids === []) {
            return [];
        }

        $options = [];
        foreach (User::query()->where('id', 'in', $ids)->fetchAll() as $user) {
            $options[(string) $user->id] = (string) ( $user->name ?? $user->login ?? '#' . $user->id );
        }

        // A user the select cannot reach (temporary accounts are scoped out) still
        // has rows in the journal — keep the option so its entries stay filterable.
        foreach ($ids as $id) {
            $options[(string) $id] ??= '#' . $id;
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public static function periodStart(string $period): ?DateTimeImmutable
    {
        if (!array_key_exists($period, self::PERIODS)) {
            return null;
        }

        $days = self::PERIODS[$period];

        return $days === 0 ? new DateTimeImmutable('today') : new DateTimeImmutable('-' . $days . ' days');
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(JournalEntry $entry): array
    {
        // A source that names its target says what happened in `description`: better than the code identifier.
        $event = JournalPresenter::event(
            $entry->action,
            $entry->tone,
            $entry->target !== null ? $entry->description : null,
        );
        $target = trim((string) ( $entry->target ?? $entry->description ?? '' ));
        $object = JournalPresenter::named(
            $target,
            $entry->meta,
            $entry->url,
            $entry->source === 'audit',
            fn(): array => $this->navigation ??= ProductShell::navigationTree(static fn(): bool => true),
        );
        $when = JournalPresenter::when($entry->occurredAt);

        return [
            'id' => $entry->id,
            'source' => $entry->source,
            'eventLabel' => $event['label'],
            'eventDetail' => $event['detail'] !== ''
                ? $event['detail']
                : PublishedFrames::detail($entry->action, $entry->meta),
            'eventIcon' => $event['icon'],
            'tone' => $event['tone'],
            'action' => $entry->action,
            'actorId' => $entry->actorId,
            'actorName' => $entry->actorName ?? __('admin-journal.system'),
            'actorLogin' => $entry->actorLogin,
            'actorAvatar' => $entry->actorAvatar,
            'objectLabel' => $object['label'],
            'objectId' => $object['id'],
            'objectUrl' => $entry->url,
            'occurredTime' => $when['time'],
            'occurredDay' => $when['day'],
            'occurredFull' => $when['full'],
        ];
    }
}
