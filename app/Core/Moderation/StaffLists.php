<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\FiltersStaffList;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Support\FluteRequest;
use Throwable;

/**
 * The standing lists modules registered, read and acted on through the same gate as the
 * queues: a list exists for an actor only with its permission, a throwing one is empty.
 */
final class StaffLists
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly InboxHistory $history,
    ) {
    }

    public function source(string $key, Actor $actor): ?StaffListSource
    {
        foreach ($this->inbox->listSources($actor) as $provider) {
            if ($provider->key() === $key) {
                return $provider;
            }
        }

        return null;
    }

    /** @return list<InboxFilter> what the list lets a moderator narrow it by; none unless it is a {@see FiltersStaffList} */
    public function filters(string $key, Actor $actor): array
    {
        $provider = $this->source($key, $actor);

        return (
            $provider instanceof FiltersStaffList
                ? $this->inbox->guard(
                    $provider,
                    static fn(): array => array_values(array_filter(
                        $provider->filters($actor),
                        static fn(mixed $filter): bool => $filter instanceof InboxFilter,
                    )),
                    [],
                )
                : []
        );
    }

    /** One page of a list. Filters are cut to the keys and values the list declared. */
    public function page(InboxQuery $query): InboxPage
    {
        $provider = $this->source($query->source, $query->actor);
        if ($provider === null) {
            return InboxPage::empty();
        }

        $filters = [];
        foreach ($this->filters($query->source, $query->actor) as $filter) {
            $value = $filter->accept($query->filters[$filter->key] ?? null);
            if ($value !== null) {
                $filters[$filter->key] = $value;
            }
        }
        $scoped = $query->withFilters($filters);

        return $this->inbox->guard($provider, static fn(): InboxPage => $provider->page($scoped), InboxPage::empty());
    }

    public function item(string $source, string $id, Actor $actor): ?InboxItem
    {
        $provider = $this->source($source, $actor);

        return $provider === null || $id === ''
            ? null
            : $this->inbox->guard($provider, static fn(): ?InboxItem => $provider->item($id, $actor), null);
    }

    /**
     * The list permission, the record and the action it offers this actor are checked
     * again here, whatever the screen showed.
     *
     * @param bool $bulk part of a selection: the record must offer the action for one
     * @throws InboxDenied
     * @throws InboxRefused the list could not carry it out; nothing was recorded
     */
    public function run(
        string $source,
        string $id,
        string $action,
        Actor $actor,
        FluteRequest $request,
        bool $bulk = false,
    ): mixed {
        $provider = $this->source($source, $actor);
        $item = $this->item($source, $id, $actor);
        $offered = $item?->action($action);
        if ($provider === null || $item === null || $offered === null || $bulk && !$offered->bulk) {
            throw new InboxDenied(sprintf('List action "%s" is not available for %s:%s.', $action, $source, $id));
        }

        $outcome = $provider->handle($item, $action, $actor, $request);
        $this->history->record($source, $id, InboxHistory::ACTION, null, ['label' => $offered->label]);

        return $outcome;
    }

    /**
     * The same action over a selection of a list, record by record, each read again and asked
     * whether it still offers the action. The login is confirmed once for the whole request.
     *
     * @param list<string> $ids
     * @return array{done: int, skipped: int, failed: list<string>}
     */
    public function bulk(string $source, array $ids, string $action, Actor $actor, FluteRequest $request): array
    {
        $report = ['done' => 0, 'skipped' => 0, 'failed' => []];
        foreach (array_unique($ids) as $id) {
            try {
                $this->run($source, (string) $id, $action, $actor, $request, bulk: true);
                $report['done']++;
            } catch (Throwable $e) {
                if (!$e instanceof InboxDenied && !$e instanceof InboxRefused) {
                    logs()->warning(sprintf('Staff list "%s" failed a bulk action: %s', $source, $e->getMessage()));
                }
                $report['skipped']++;
                $report['failed'][] = (string) $id;
            }
        }

        return $report;
    }
}
