<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Players\Actor;

/**
 * What one request to the moderation page asks for, already cut to what the actor may
 * see: the view, its source, the filters and the record or player to open.
 */
final class StaffRequest
{
    public const QUEUE = 'queue';
    public const MINE = 'mine';
    public const ONLINE = 'online';
    public const ACTIVITY = 'activity';
    public const TEAM = 'team';
    public const LISTS = 'list';
    public const SEARCH = 'search';

    public const PER_PAGE = 20;

    /** Tabs of the panel, in their order; the first one that exists opens by default. */
    public const TABS = ['record', 'player', 'notes', 'history'];

    /** Id of the panel region: a request that targets it gets the panel alone. */
    public const PANEL = 'staff-detail';

    /**
     * @param list<InboxSource> $sources
     * @param list<StaffActivitySource> $activities
     * @param list<StaffActivitySource> $teams
     * @param list<StaffListSource> $lists
     * @param array<string, string> $filters
     * @param list<string> $only the core's own filters, {@see QueueReader}
     * @param list<string> $picked ids the queue is narrowed to: what a bulk action left undone
     * @param bool $everyones records colleagues are working are listed too
     */
    public function __construct(
        public readonly Actor $actor,
        public readonly string $view,
        public readonly array $sources,
        public readonly array $activities,
        public readonly array $teams,
        public readonly array $lists,
        public readonly ?InboxSource $source,
        public readonly ?StaffActivitySource $activity,
        public readonly ?StaffActivitySource $team,
        public readonly ?StaffListSource $list,
        public readonly string $key,
        public readonly string $itemId,
        public readonly int $staff,
        public readonly string $find,
        public readonly array $filters,
        public readonly array $only,
        public readonly bool $newest,
        public readonly string $query,
        public readonly int $page,
        public readonly bool $everyones,
        public readonly array $picked,
        public readonly int $player,
        public readonly int $serverId,
        public readonly bool $partial,
        public readonly string $tab,
    ) {
    }

    public function me(): int
    {
        return (int) $this->actor->id();
    }

    public function shown(): InboxSource|StaffActivitySource|StaffListSource|null
    {
        return $this->source ?? $this->activity ?? $this->team ?? $this->list;
    }

    /**
     * The address of this state, without what is empty.
     *
     * @return array<string, mixed>
     */
    public function here(?string $source, ?string $item, int $page): array
    {
        return self::clean([
            'view' => $this->view,
            'source' => $source,
            'staff' => $this->staff > 0 ? $this->staff : null,
            'find' => $this->find,
            'q' => $this->query,
            'f' => $this->filters,
            'only' => array_fill_keys($this->only, 1),
            'sort' => $this->newest ? 'new' : null,
            'claims' => $this->everyones && $this->source !== null ? 'all' : null,
            'picked' => implode(',', $this->picked),
            'page' => $page > 1 ? $page : null,
            'item' => $item,
        ]);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function clean(array $query): array
    {
        return array_filter($query, static fn(mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
