<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\CountsOverdue;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\Contracts\TeamActivitySource;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * The moderator's shared inbox: every queue a module registered, cut to what the actor
 * holds the source's permission for. Both screens — the admin inbox and the staff
 * workplace on the site — read and act through here, so the gate is in one place.
 * A source that throws is logged and treated as empty. `$can` defaults to the actor's rights.
 */
final class Inbox
{
    /** Wire surface that runs item actions from the site. */
    public const ACTIONS_SURFACE = 'moderation.inbox';

    /** Who may see the records of every staff member, not only their own. */
    public const TEAM_PERMISSION = 'moderation.team';

    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly InboxClaims $claims,
        private readonly InboxHistory $history,
    ) {
    }

    /** Whether a queue, a feed or a list of this key exists, whoever is asking: an address naming it is refused, not swapped. */
    public function knows(string $key): bool
    {
        foreach ([SurfaceKeys::MODERATION_INBOX, SurfaceKeys::STAFF_ACTIVITY, SurfaceKeys::STAFF_LIST] as $surface) {
            foreach ($this->registry->providers($surface) as $provider) {
                if (method_exists($provider, 'key') && $this->guard($provider, $provider->key(...), '') === $key) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Whether any queue exists at all, whoever is asking. */
    public function registered(): bool
    {
        return $this->registry->has(SurfaceKeys::MODERATION_INBOX);
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<InboxSource>
     */
    public function sources(Actor $actor, ?callable $can = null): array
    {
        return $this->permitted(SurfaceKeys::MODERATION_INBOX, InboxSource::class, $actor, $can);
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<StaffActivitySource>
     */
    public function activitySources(Actor $actor, ?callable $can = null): array
    {
        return $this->permitted(SurfaceKeys::STAFF_ACTIVITY, StaffActivitySource::class, $actor, $can);
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<StaffListSource>
     */
    public function listSources(Actor $actor, ?callable $can = null): array
    {
        return $this->permitted(SurfaceKeys::STAFF_LIST, StaffListSource::class, $actor, $can);
    }

    /**
     * Whether the staff workplace opens for this actor.
     *
     * @param null|callable(string): bool $can
     */
    public function open(Actor $actor, ?callable $can = null): bool
    {
        return (
            $this->sources($actor, $can) !== []
            || $this->activitySources($actor, $can) !== []
            || $this->listSources($actor, $can) !== []
        );
    }

    /** Whether the moderation page, its menu entry and its header button exist for this actor. */
    public function opensFor(Actor $actor): bool
    {
        return $this->open($actor) || $actor->can('admin');
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<InboxFilter>
     */
    public function filters(string $source, Actor $actor, ?callable $can = null): array
    {
        $provider = $this->source($source, $actor, $can);

        return (
            $provider === null
                ? []
                : $this->guard(
                    $provider,
                    static fn(): array => array_values(array_filter(
                        $provider->filters($actor),
                        static fn(mixed $filter): bool => $filter instanceof InboxFilter,
                    )),
                    [],
                )
        );
    }

    /**
     * One page of a queue. Filters are cut to the keys and values the source declared.
     *
     * @param null|callable(string): bool $can
     */
    public function page(InboxQuery $query, ?callable $can = null): InboxPage
    {
        $provider = $this->source($query->source, $query->actor, $can);
        if ($provider === null) {
            return InboxPage::empty();
        }

        $filters = [];
        foreach ($this->filters($query->source, $query->actor, $can) as $filter) {
            $value = $filter->accept($query->filters[$filter->key] ?? null);
            if ($value !== null) {
                $filters[$filter->key] = $value;
            }
        }
        $scoped = $query->withFilters($filters);

        return $this->guard($provider, static fn(): InboxPage => $provider->page($scoped), InboxPage::empty());
    }

    /**
     * Overdue items per permitted source that can count them.
     *
     * @param null|callable(string): bool $can
     * @return array<string, int>
     */
    public function overdue(Actor $actor, ?callable $can = null): array
    {
        $counts = [];
        foreach ($this->sources($actor, $can) as $provider) {
            if ($provider instanceof CountsOverdue) {
                $counts[$provider->key()] = $this->guard(
                    $provider,
                    static fn(): int => max(0, $provider->overdue($actor)),
                    0,
                );
            }
        }

        return array_filter($counts);
    }

    /**
     * @param null|callable(string): bool $can
     */
    public function activity(string $source, InboxQuery $query, ?callable $can = null): InboxPage
    {
        foreach ($this->activitySources($query->actor, $can) as $provider) {
            if ($this->guard($provider, static fn(): string => $provider->key(), '') === $source) {
                return $this->guard(
                    $provider,
                    static fn(): InboxPage => $provider->page($query->actor, $query),
                    InboxPage::empty(),
                );
            }
        }

        return InboxPage::empty();
    }

    /**
     * What the whole team did, from one activity source that can tell; open to holders of
     * {@see TEAM_PERMISSION} only.
     *
     * @param null|callable(string): bool $can
     */
    public function team(string $source, InboxQuery $query, ?int $staffUserId = null, ?callable $can = null): InboxPage
    {
        foreach ($this->teamSources($query->actor, $can) as $provider) {
            if ($this->guard($provider, static fn(): string => $provider->key(), '') === $source) {
                return $this->guard(
                    $provider,
                    static fn(): InboxPage => $provider->teamPage($query->actor, $query, $staffUserId),
                    InboxPage::empty(),
                );
            }
        }

        return InboxPage::empty();
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<StaffActivitySource&TeamActivitySource>
     */
    public function teamSources(Actor $actor, ?callable $can = null): array
    {
        if (!( $can ?? $actor->can(...) )(self::TEAM_PERMISSION)) {
            return [];
        }

        return array_values(array_filter(
            $this->activitySources($actor, $can),
            static fn(StaffActivitySource $source): bool => $source instanceof TeamActivitySource,
        ));
    }

    /**
     * Waiting items per permitted source.
     *
     * @param null|callable(string): bool $can
     * @return array<string, int>
     */
    public function counts(Actor $actor, ?callable $can = null): array
    {
        $counts = [];
        foreach ($this->sources($actor, $can) as $provider) {
            $counts[$provider->key()] = $this->guard(
                $provider,
                static fn(): int => max(0, $provider->count($actor)),
                0,
            );
        }

        return $counts;
    }

    /**
     * @param null|callable(string): bool $can
     */
    public function item(string $source, string $id, Actor $actor, ?callable $can = null): ?InboxItem
    {
        $provider = $this->source($source, $actor, $can);

        return $provider === null || $id === ''
            ? null
            : $this->guard($provider, static fn(): ?InboxItem => $provider->item($id, $actor), null);
    }

    /**
     * Runs an action over one item. The source permission, the item and the action it
     * offers this actor are all checked again here, whatever the screen showed.
     *
     * @param null|callable(string): bool $can
     * @throws InboxDenied
     * @throws InboxRefused the source could not carry it out; nothing was recorded
     */
    public function run(
        string $source,
        string $id,
        string $action,
        Actor $actor,
        FluteRequest $request,
        ?callable $can = null,
        bool $bulk = false,
    ): mixed {
        $provider = $this->source($source, $actor, $can);
        $item = $provider === null ? null : $this->item($source, $id, $actor, $can);
        $offered = $item?->action($action);
        // A selection has no place to re-confirm the login, so an elevated action runs one at a time.
        $selectable = $offered !== null && $offered->bulk && !$offered->elevated;
        if ($provider === null || $item === null || $offered === null || $bulk && !$selectable) {
            throw new InboxDenied(sprintf('Inbox action "%s" is not available for %s:%s.', $action, $source, $id));
        }

        $outcome = $provider->handle($item, $action, $actor, $request);
        $this->history->record($source, $id, InboxHistory::ACTION, null, ['label' => $offered->label]);
        InboxTally::forget($actor, $this->sources($actor, $can));
        $this->claims->release($source, $id);

        return $outcome;
    }

    /**
     * The same action over a selection, record by record; a denied or failed one is
     * counted and the rest go on.
     *
     * @param list<string> $ids
     * @param null|callable(string): bool $can
     * @return array{done: int, skipped: int, failed: list<string>}
     */
    public function bulk(
        string $source,
        array $ids,
        string $action,
        Actor $actor,
        FluteRequest $request,
        ?callable $can = null,
    ): array {
        $report = ['done' => 0, 'skipped' => 0, 'failed' => []];
        foreach (array_unique($ids) as $id) {
            try {
                $this->run($source, $id, $action, $actor, $request, $can, true);
                $report['done']++;
            } catch (Throwable $e) {
                if (!$e instanceof InboxDenied) {
                    $this->warn($source, $e);
                }
                $report['skipped']++;
                $report['failed'][] = (string) $id;
            }
        }

        return $report;
    }

    /**
     * @param null|callable(string): bool $can
     */
    public function source(string $key, Actor $actor, ?callable $can = null): ?InboxSource
    {
        foreach ($this->sources($actor, $can) as $provider) {
            if ($provider->key() === $key) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * The permission lives on the source, not on its attribute, so it is checked here
     * and not by the registry.
     *
     * @template P of InboxSource|StaffActivitySource|StaffListSource
     * @param class-string<P> $contract
     * @param null|callable(string): bool $can
     * @return list<P>
     */
    private function permitted(string $key, string $contract, Actor $actor, ?callable $can): array
    {
        $can ??= static fn(string $permission): bool => $actor->can($permission);

        $out = [];
        foreach ($this->registry->providersAs($key, $contract) as $provider) {
            $allowed = $this->guard(
                $provider,
                static function () use ($provider, $can): bool {
                    $permission = $provider->permission();

                    // A source without a permission would be open to every visitor.
                    return $permission !== '' && $provider->key() !== '' && $can($permission);
                },
                false,
            );
            if ($allowed) {
                $out[] = $provider;
            }
        }

        return $out;
    }

    /**
     * @template T
     * @param callable(): T $call
     * @param T $fallback
     * @return T
     */
    public function guard(object $provider, callable $call, mixed $fallback): mixed
    {
        try {
            return $call();
        } catch (Throwable $e) {
            $this->warn($provider::class, $e);

            return $fallback;
        }
    }

    private function warn(string $source, Throwable $e): void
    {
        if (function_exists('logs')) {
            try {
                logs()->warning('Inbox source failed: ' . $e->getMessage(), ['source' => $source]);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — logging must not turn a skipped source into a failed screen
            }
        }
    }
}
