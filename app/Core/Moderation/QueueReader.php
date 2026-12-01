<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;

/**
 * What the core adds on top of a source's page: filters, reversed order, the waiting list. Permission checks stay in Inbox.
 */
final class QueueReader
{
    /** Filters the core itself offers on every queue. */
    public const ONLY_URGENT = 'urgent';
    public const ONLY_OVERDUE = 'overdue';

    private const WINDOW_PAGES = 5;
    private const WINDOW_PAGE = 100;

    public function __construct(
        private readonly Inbox $inbox,
    ) {
    }

    /**
     * Filters and reorders a source's page; with none asked, it is the source's page as is.
     * ponytail: the core cannot ask a source for these, so it reads the first 500 items
     * and narrows them in memory; a longer queue needs the contract to carry them.
     * Records a colleague holds (`$hidden`) are first asked of the source through
     * {@see InboxQuery::$exclude}; the window is read only when the source ignored that.
     * ponytail: a source that ignores it is noticed by a hidden record on the page it
     * returned — on a page that happens to hold none its total still counts them.
     *
     * @param list<string> $only {@see ONLY_URGENT}, {@see ONLY_OVERDUE}
     * @param null|callable(string): bool $can
     * @param list<string> $hidden ids left out: records a colleague is working
     */
    public function arranged(
        InboxQuery $query,
        array $only = [],
        bool $newestFirst = false,
        ?callable $can = null,
        array $hidden = [],
    ): InboxPage {
        if ($only === [] && !$newestFirst) {
            $page = $this->inbox->page(self::query($query, $query->page, $query->perPage, $hidden), $can);
            if ($hidden === [] || array_intersect(array_column($page->items, 'id'), $hidden) === []) {
                return $page;
            }
        }

        $items = [];
        for ($page = 1; $page <= self::WINDOW_PAGES; $page++) {
            $chunk = $this->inbox->page(self::query($query, $page, self::WINDOW_PAGE, $hidden), $can)->items;
            array_push($items, ...$chunk);
            if (count($chunk) < self::WINDOW_PAGE) {
                break;
            }
        }

        $now = new DateTimeImmutable();
        $items = array_values(array_filter(
            $items,
            static fn(InboxItem $item): bool => (
                !in_array($item->id, $hidden, true)
                && ( !in_array(self::ONLY_URGENT, $only, true) || $item->urgent )
                && ( !in_array(self::ONLY_OVERDUE, $only, true) || $item->overdue($now) )
            ),
        ));
        if ($newestFirst) {
            usort($items, static fn(InboxItem $a, InboxItem $b): int => $b->at <=> $a->at);
        }

        return new InboxPage(array_slice($items, $query->offset(), $query->perPage), count($items));
    }

    /** @param list<string> $exclude */
    private static function query(InboxQuery $query, int $page, int $perPage, array $exclude): InboxQuery
    {
        return new InboxQuery(
            $query->actor,
            $query->source,
            $query->filters,
            $query->search,
            $page,
            $perPage,
            $exclude,
        );
    }

    /**
     * The few items to look at first across every permitted queue: urgent ones, overdue ones, then the oldest.
     * ponytail: reads the first page of each source as the source orders it; a source that
     * lists newest first shows its newest here — give sources a sort hint when that matters.
     *
     * @param null|callable(string): bool $can
     * @return list<array{source: InboxSource, item: InboxItem}>
     */
    public function waiting(Actor $actor, int $limit = 6, ?callable $can = null): array
    {
        $entries = [];
        foreach ($this->inbox->sources($actor, $can) as $provider) {
            foreach ($this->inbox->page(
                new InboxQuery($actor, $provider->key(), perPage: $limit),
                $can,
            )->items as $item) {
                $entries[] = ['source' => $provider, 'item' => $item];
            }
        }

        $now = new DateTimeImmutable();
        $rank = static fn(InboxItem $item): array => [
            !$item->urgent,
            !$item->overdue($now),
            $item->at?->getTimestamp() ?? PHP_INT_MAX,
        ];
        usort($entries, static fn(array $a, array $b): int => $rank($a['item']) <=> $rank($b['item']));

        return array_slice($entries, 0, max(1, $limit));
    }

    /**
     * The records before and after the selected one; at a page edge the neighbour is read from the next page.
     *
     * @param list<InboxItem> $items
     * @param callable(int): ?InboxPage $read
     * @return array{prev: ?array{item: string, page: int}, next: ?array{item: string, page: int}}
     */
    public static function neighbours(array $items, ?string $id, int $page, int $pages, callable $read): array
    {
        $ids = array_column($items, 'id');
        $index = $id === null ? false : array_search($id, $ids, true);
        $steps = ['prev' => null, 'next' => null];
        if ($index === false) {
            return $steps;
        }

        foreach (['prev' => -1, 'next' => 1] as $side => $shift) {
            $at = $page;
            $neighbour = $ids[$index + $shift] ?? null;
            if ($neighbour === null && ( $shift < 0 ? $page > 1 : $page < $pages )) {
                $at = $page + $shift;
                $beyond = array_column($read($at)->items ?? [], 'id');
                $neighbour = $shift < 0 ? end($beyond) : reset($beyond);
            }
            if (is_string($neighbour)) {
                $steps[$side] = ['item' => $neighbour, 'page' => $at];
            }
        }

        return $steps;
    }
}
