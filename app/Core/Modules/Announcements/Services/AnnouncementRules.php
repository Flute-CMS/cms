<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Services;

use Flute\Core\Database\Entities\Announcement;

/**
 * Pure rules over an {@see AnnouncementSnapshot}: state on a clock, audience,
 * page matching, countdown text. Times are unix seconds.
 */
final class AnnouncementRules
{
    public const STATES = ['draft', 'scheduled', 'live', 'ended'];

    public const BUTTON_STYLES = ['primary', 'secondary', 'link'];

    private const ICON = '/^[a-z0-9]+(?:\.[a-z0-9-]+){1,3}$/';

    /** A site path (never `//host` or `/\\host`) or an http(s) address. */
    public static function isLink(?string $url): bool
    {
        return $url !== null && preg_match('#^(/(?![/\\\\])|https?://)#i', $url) === 1;
    }

    /** An icon key of the core packs (`sl.linear.star`), never inline SVG or a path. */
    public static function isIcon(?string $icon): bool
    {
        return $icon !== null && strlen($icon) <= 255 && preg_match(self::ICON, $icon) === 1;
    }

    public static function state(AnnouncementSnapshot $a, int $now): string
    {
        return match (true) {
            $a->status !== 'published' => 'draft',
            $a->startsAt !== null && $a->startsAt > $now => 'scheduled',
            $a->endsAt !== null
                && $a->endsAt <= $now,
            // A countdown without a text for "after" ends the announcement at zero.
            $a->countdownAt !== null && $a->countdownAt <= $now && self::blank($a->afterText),
                => 'ended',
            default => 'live',
        };
    }

    public static function stateOf(Announcement $a, ?int $now = null): string
    {
        return self::state(AnnouncementSnapshot::of($a), $now ?? time());
    }

    /** @param list<int> $roleIds */
    public static function matchesAudience(AnnouncementSnapshot $a, bool $loggedIn, array $roleIds): bool
    {
        return match ($a->audience) {
            'guests' => !$loggedIn,
            'users' => $loggedIn,
            'roles' => $loggedIn && array_intersect($a->roles, $roleIds) !== [],
            default => true,
        };
    }

    public static function matchesPage(AnnouncementSnapshot $a, string $path): bool
    {
        if ($a->pagesMode === 'all' || $a->pages === []) {
            return true;
        }

        $hit = false;
        foreach ($a->pages as $pattern) {
            if (self::pathMatches($pattern, $path)) {
                $hit = true;

                break;
            }
        }

        return $a->pagesMode === 'only' ? $hit : !$hit;
    }

    /**
     * `/news/*` matches `/news` and everything under it; `*` elsewhere is a
     * wildcard; otherwise the path must match exactly (trailing slash ignored).
     */
    public static function pathMatches(string $pattern, string $path): bool
    {
        $pattern = self::normalize($pattern);
        $path = self::normalize($path);

        if (str_ends_with($pattern, '/*') && $path === substr($pattern, 0, -2)) {
            return true;
        }

        return str_contains($pattern, '*') ? fnmatch($pattern, $path, FNM_CASEFOLD) : strcasecmp($pattern, $path) === 0;
    }

    /** @return list<string> one pattern per line, blanks dropped */
    public static function patterns(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out[] = self::normalize($line);
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Shows the two biggest units of a positive duration.
     *
     * @param array{d: string, h: string, m: string, s: string} $units
     */
    public static function countdown(int $seconds, array $units): string
    {
        $seconds = max(0, $seconds);
        $parts = [
            ['d', intdiv($seconds, 86_400)],
            ['h', intdiv($seconds % 86_400, 3600)],
            ['m', intdiv($seconds % 3600, 60)],
            ['s', $seconds % 60],
        ];

        $first = 3;
        foreach ($parts as $i => [, $value]) {
            if ($value > 0) {
                $first = $i;

                break;
            }
        }

        [$key, $value] = $parts[$first];
        $out = $value . ' ' . $units[$key];
        if ($first < 3 && $parts[$first + 1][1] > 0) {
            [$nextKey, $nextValue] = $parts[$first + 1];
            $out .= ' ' . $nextValue . ' ' . $units[$nextKey];
        }

        return $out;
    }

    public static function blank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }

    private static function normalize(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
