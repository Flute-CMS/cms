<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Services;

use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Database\Entities\AnnouncementDismissal;
use Flute\Core\Database\Entities\User;
use Throwable;

/**
 * What a visitor sees: the published, not yet ended announcements are one
 * cache entry (60 s); audience, page, schedule and dismissals are filtered
 * per request in PHP, so the cost does not grow with visitors or roles.
 */
final class AnnouncementService
{
    public const CACHE_KEY = 'flute.announcements.active.v2';

    /** Browser-scope dismissals: `<id>-<hash>` tokens joined by dots. */
    public const COOKIE = 'flute_announce';

    /** @return list<AnnouncementSnapshot> */
    public function active(): array
    {
        try {
            /** @var AbstractCacheDriver $cache */
            $cache = cache();
            // @mago-expect analysis:mixed-assignment — the cache returns whatever was stored; filtered below
            $rows = $cache->callback(
                self::CACHE_KEY,
                static function (): array {
                    $out = [];
                    // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
                    $now = time();
                    foreach (Announcement::query()->where('status', 'published')->fetchAll() as $a) {
                        // Ended stays ended: time only moves forward.
                        if ($a instanceof Announcement && AnnouncementRules::stateOf($a, $now) !== 'ended') {
                            $out[] = AnnouncementSnapshot::of($a);
                        }
                    }

                    return $out;
                },
                60,
            );
        } catch (Throwable $e) {
            logs()->warning('Announcements unavailable: ' . $e->getMessage());

            return [];
        }

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if ($row instanceof AnnouncementSnapshot) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $dismissed tokens from the browser cookie
     * @return array{bar: AnnouncementSnapshot|null, popup: AnnouncementSnapshot|null}
     */
    public function visible(string $path, ?User $user, array $dismissed): array
    {
        if (!config('app.announcements_enabled', true)) {
            return ['bar' => null, 'popup' => null];
        }

        $roleIds = [];
        foreach ($user->roles ?? [] as $role) {
            $roleIds[] = (int) $role->id;
        }

        $active = $this->active();
        $userScoped =
            $user !== null && array_filter($active, static fn($a): bool => $a->dismissScope === 'user') !== [];

        return self::pick(
            $active,
            $path,
            $user !== null,
            $roleIds,
            $userScoped ? [...$dismissed, ...$this->userTokens($user)] : $dismissed,
            time(),
        );
    }

    /**
     * Highest priority (then newest) live bar and pop-up that match; a
     * remembered one (closed bar, "once" pop-up) is skipped for the next.
     *
     * @param list<AnnouncementSnapshot> $active
     * @param list<int>    $roleIds
     * @param list<string> $seen dismissal tokens
     * @return array{bar: AnnouncementSnapshot|null, popup: AnnouncementSnapshot|null}
     */
    public static function pick(
        array $active,
        string $path,
        bool $loggedIn,
        array $roleIds,
        array $seen,
        int $now,
    ): array {
        usort(
            $active,
            static fn(AnnouncementSnapshot $x, AnnouncementSnapshot $y): int => (
                [$y->priority, $y->id] <=> [
                    $x->priority,
                    $x->id,
                ]
            ),
        );

        $seen = array_flip($seen);
        $out = ['bar' => null, 'popup' => null];

        foreach ($active as $a) {
            $slot = $a->type === 'popup' ? 'popup' : 'bar';
            $remembered = $slot === 'bar' ? $a->dismissible : $a->frequency === 'once';

            if (
                $out[$slot] === null
                && AnnouncementRules::state($a, $now) === 'live'
                && AnnouncementRules::matchesAudience($a, $loggedIn, $roleIds)
                && AnnouncementRules::matchesPage($a, $path)
                && !( $remembered && isset($seen[$a->token()]) )
            ) {
                $out[$slot] = $a;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function cookieTokens(?string $cookie): array
    {
        $tokens = [];
        foreach (explode('.', (string) $cookie) as $token) {
            if (preg_match('/^\d{1,10}-[0-9a-f]{8}$/', $token) === 1) {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    public function dismissForUser(User $user, Announcement $a): void
    {
        $row = AnnouncementDismissal::query()
            ->where('user_id', $user->id)
            ->where('announcement_id', $a->id)
            ->fetchOne();

        if (!$row instanceof AnnouncementDismissal) {
            $row = new AnnouncementDismissal();
            $row->user_id = $user->id;
            $row->announcement_id = $a->id;
        }

        $row->hash = AnnouncementSnapshot::of($a)->hash();
        $row->save();
    }

    public static function forget(): void
    {
        /** @var AbstractCacheDriver $cache */
        $cache = cache();
        $cache->delete(self::CACHE_KEY);
        \Flute\Core\Kernel\PageCacheStore::flush($cache);
    }

    /** @return list<string> */
    private function userTokens(User $user): array
    {
        $tokens = [];
        // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
        foreach (AnnouncementDismissal::query()->where('user_id', $user->id)->fetchAll() as $row) {
            if ($row instanceof AnnouncementDismissal) {
                $tokens[] = $row->announcement_id . '-' . $row->hash;
            }
        }

        return $tokens;
    }
}
