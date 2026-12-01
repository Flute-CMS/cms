<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Support\LoadedUsers;
use Flute\Core\Modules\Profile\Contracts\NameDecoration;
use Flute\Core\Modules\Profile\Values\Decoration;
use Flute\Core\Support\UserData;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Decorations of a nickname from every {@see NameDecoration}, cut to what fits:
 * a few badges, one tag, one style, one frame. Lower `order` wins, then registration order.
 *
 * Per request: a list calls {@see preload()} with its user ids before rendering names; without it the first
 * name preloads every user already loaded in the request ({@see LoadedUsers}).
 */
final class NameDecorations
{
    private const DEFAULT_MAX_BADGES = 2;

    /** @var array<int, true> */
    private array $preloaded = [];

    /** @var array<int, array<string, list<Decoration>>> names answered in this request: kept ones and fresh ones */
    private array $single = [];

    /** @var array<int, User> accounts the page handed over by name, not to be read again */
    private array $given = [];

    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly ?int $maxBadges = null,
    ) {
    }

    /** @param iterable<int|string> $userIds */
    public function preload(iterable $userIds): void
    {
        $ids = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset($this->preloaded[$id])) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return;
        }

        // Kept between requests per account ({@see UserData}): one read for the whole list; the providers are asked,
        // together, only about the accounts not kept or changed since.
        $this->single = UserData::rememberEach(self::cacheName(), array_values($ids), function (array $missing): array {
            $this->preloaded += array_fill_keys($missing, true);
            foreach ($this->providers() as $provider) {
                try {
                    $provider->preload($missing);
                } catch (Throwable $e) {
                    $this->warn($provider, $e);
                }
            }
            $out = [];
            foreach ($this->users($missing) as $user) {
                $out[(int) $user->id] = $this->collect($user);
            }

            return $out;
        }) + $this->single;
        $this->preloaded += array_fill_keys(array_values($ids), true);
    }

    /**
     * Some decorations show only to a signed-in viewer (a section closed to guests): kept apart for the two.
     */
    private static function cacheName(): string
    {
        $viewer = function_exists('user') ? user()->getCurrentUser() : null;

        return 'name.decorations.' . ( $viewer === null ? 'guest' : 'member' );
    }

    /**
     * @param list<int> $ids
     * @return list<User> the ones the page named, those in the heap, the rest in one query
     */
    private function users(array $ids): array
    {
        $users = [];
        $missing = [];
        foreach ($ids as $id) {
            $loaded = $this->given[$id] ?? null;
            try {
                $loaded ??= orm()->get(User::class, ['id' => $id], false);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — no ORM (a unit run): the account goes by its id.
            }
            if ($loaded instanceof User) {
                $users[$id] = $loaded;
            } else {
                $missing[] = $id;
            }
        }
        try {
            foreach ($missing === []
                ? []
                : User::query()
                    ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($missing))
                    ->fetchAll() as $user) {
                if ($user instanceof User) {
                    $users[(int) $user->id] = $user;
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the decorations are read by id below.
        }
        // The providers have preloaded by id: an account read nowhere still gets its decorations.
        foreach (array_diff($ids, array_keys($users)) as $id) {
            $users[$id] = new User();
            $users[$id]->id = $id;
        }

        return array_values($users);
    }

    /**
     * @param ?int $badges fewer badges than the site allows (0 = none), for dense lists
     * @return array{badges: list<Decoration>, tag: ?Decoration, style: ?Decoration, frame: ?Decoration}
     */
    public function of(User $user, ?int $badges = null): array
    {
        $bySlot = array_fill_keys(Decoration::SLOTS, []);
        if (isset($user->id)) {
            $id = (int) $user->id;
            if (!isset($this->single[$id])) {
                $this->given[$id] = $user;
                // A name not in a preloaded list: preloaded with its neighbours in the request.
                $this->preload([$id, ...LoadedUsers::ids()]);
            }
            $bySlot = $this->single[$id] ?? $this->collect($user);
        }

        $limit = $this->limit();

        return [
            'badges' => array_slice($bySlot[Decoration::SLOT_BADGE], 0, max(0, min($badges ?? $limit, $limit))),
            'tag' => $bySlot[Decoration::SLOT_TAG][0] ?? null,
            'style' => $bySlot[Decoration::SLOT_STYLE][0] ?? null,
            'frame' => $bySlot[Decoration::SLOT_FRAME][0] ?? null,
        ];
    }

    /** @return array<string, list<Decoration>> slot => decorations, in order */
    private function collect(User $user): array
    {
        $bySlot = array_fill_keys(Decoration::SLOTS, []);
        foreach ($this->providers() as $provider) {
            try {
                $decoration = $provider->provide($user);
            } catch (Throwable $e) {
                $this->warn($provider, $e);

                continue;
            }
            if ($decoration instanceof Decoration) {
                $bySlot[$decoration->slot][] = $decoration;
            }
        }
        foreach ($bySlot as &$slot) {
            usort($slot, static fn(Decoration $a, Decoration $b): int => $a->order <=> $b->order);
        }
        unset($slot);

        return $bySlot;
    }

    private function limit(): int
    {
        if ($this->maxBadges !== null) {
            return $this->maxBadges;
        }

        return function_exists('config')
            ? (int) config('profile.name.max_badges', self::DEFAULT_MAX_BADGES)
            : self::DEFAULT_MAX_BADGES;
    }

    /** @return list<NameDecoration> */
    private function providers(): array
    {
        return $this->registry->providersAs(SurfaceKeys::USER_NAME_DECORATION, NameDecoration::class);
    }

    private function warn(object $provider, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning('Name decoration provider failed: ' . $e->getMessage(), ['provider' => $provider::class]);
        }
    }
}
