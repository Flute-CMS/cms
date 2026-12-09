<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

use Flute\Core\Database\Entities\User;

/**
 * What an admin has seen, stored on the user (users.onboarding, key => unix time) so it follows them across devices.
 */
final class OnboardingState
{
    public const SETUP_DONE = 'setup.done';

    public const TUTORIALS = 'home.tutorials';

    public const KEYS = [self::SETUP_DONE, self::TUTORIALS];

    /** Hint keys come from page markup, not a registry, so one admin's map stops growing here. */
    public const HINT_LIMIT = 200;

    /** Key that hides the sidebar update card for one engine version; null for a malformed version. */
    public static function updateKey(string $version): ?string
    {
        return preg_match('/^[0-9A-Za-z][0-9A-Za-z.+\-]{0,31}$/', $version) === 1 ? 'update.' . $version : null;
    }

    /** Key that drops one step that does not fit this site from the setup checklist; null for a malformed step key. */
    public static function skipKey(string $step): ?string
    {
        return preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $step) === 1 ? 'setup.skip.' . $step : null;
    }

    /** Key that hides one contextual page hint for good; null for a malformed slug. */
    public static function hintKey(string $slug): ?string
    {
        return preg_match('/^[a-z0-9][a-z0-9.-]{0,47}$/', $slug) === 1 ? 'hint.' . $slug : null;
    }

    /** False once the current admin closed the hint: a page asks this before it pays for the hint's condition. */
    public static function hintOpen(string $slug): bool
    {
        $key = self::hintKey($slug);

        return $key !== null && !self::has(user()->getCurrentUser(), $key);
    }

    public static function isKnown(string $key, AnnouncementRegistry $announcements): bool
    {
        return (
            in_array($key, self::KEYS, true)
            || $announcements->has($key)
            || str_starts_with($key, 'hint.')
            && self::hintKey(substr($key, 5)) === $key
            || str_starts_with($key, 'update.')
            && self::updateKey(substr($key, 7)) === $key
        );
    }

    /** @return array<string, int> */
    public static function seen(?User $user): array
    {
        $seen = [];
        // @mago-expect analysis:mixed-assignment — decoded JSON, checked below
        foreach ($user->onboarding ?? [] as $key => $at) {
            if (is_string($key) && is_int($at)) {
                $seen[$key] = $at;
            }
        }

        return $seen;
    }

    public static function has(?User $user, string $key): bool
    {
        return isset(self::seen($user)[$key]);
    }

    public static function mark(User $user, string $key, ?int $now = null): void
    {
        $user->onboarding = self::with(self::seen($user), $key, $now ?? time());
        // @mago-expect analysis:invalid-method-access — Cycle's transaction helper, unseen by the analyzer
        transaction($user)->run();
    }

    /** @param callable(string): bool $which keys to show again */
    public static function forget(User $user, callable $which): void
    {
        $user->onboarding = array_filter(
            self::seen($user),
            static fn(string $key): bool => !$which($key),
            ARRAY_FILTER_USE_KEY,
        );
        // @mago-expect analysis:invalid-method-access — Cycle's transaction helper, unseen by the analyzer
        transaction($user)->run();
    }

    /**
     * @param array<string, int> $seen
     * @return array<string, int>
     */
    public static function with(array $seen, string $key, int $now): array
    {
        $seen[$key] ??= $now;

        return $seen;
    }
}
