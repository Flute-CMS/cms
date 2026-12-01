<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Onboarding;

use Flute\Core\Database\Entities\User;

/**
 * What the editor has taught a person: flat `studio.*` keys with int values inside the user's onboarding map
 * (`users.onboarding`), next to the admin's own keys. The admin rewrites that map from its int entries only,
 * so every value here is an int: a unix time, or a show count for `shown.*`.
 */
final class HintState
{
    public const PREFIX = 'studio.';

    public const HINTS = [
        'add',
        'inline',
        'drag',
        'columns',
        'phone',
        'draft',
        'publish-undo',
        'faster-duplicate',
        'faster-undo',
        'faster-remove',
    ];

    public const STEPS = ['add', 'text', 'phone', 'preview', 'publish'];

    private const FLAGS = ['off', 'welcome', 'checklist', 'checklist-hidden'];

    private const MAX_SHOWN = 9;

    /** @return array<string, int> keys without the prefix */
    public static function of(?User $user): array
    {
        $out = [];
        // @mago-expect analysis:mixed-assignment — decoded JSON, checked below
        foreach ($user->onboarding ?? [] as $key => $value) {
            if (is_string($key) && is_int($value) && str_starts_with($key, self::PREFIX)) {
                $out[substr($key, strlen(self::PREFIX))] = $value;
            }
        }

        return $out;
    }

    /**
     * Applies `{key: int}` (0 removes the key) and `reset` (every hint offered again) to the whole map.
     * Unknown keys are ignored: the map must not grow with whatever a client posts.
     *
     * @param array<array-key, mixed> $map the user's onboarding map
     * @param array<array-key, mixed> $patch
     * @return array<array-key, mixed>
     */
    public static function apply(array $map, array $patch, bool $reset, int $now): array
    {
        if ($reset) {
            foreach (array_keys($map) as $key) {
                if (is_string($key) && preg_match('/^studio\.(done|shown)\./', $key) === 1) {
                    unset($map[$key]);
                }
            }
        }

        // @mago-expect analysis:mixed-assignment — client JSON, narrowed below
        foreach ($patch as $key => $value) {
            if (!is_string($key) || !self::known($key) || !is_int($value) || $value < 0) {
                continue;
            }

            if ($value === 0) {
                unset($map[self::PREFIX . $key]);
            } else {
                $map[self::PREFIX . $key] = str_starts_with($key, 'shown.') ? min($value, self::MAX_SHOWN) : $now;
            }
        }

        return $map;
    }

    /** @param array<array-key, mixed> $patch */
    public static function save(User $user, array $patch, bool $reset): void
    {
        $user->onboarding = self::apply($user->onboarding ?? [], $patch, $reset, time());
        // @mago-expect analysis:invalid-method-access — Cycle's transaction helper, unseen by the analyzer
        transaction($user)->run();
    }

    public static function known(string $key): bool
    {
        if (in_array($key, self::FLAGS, true)) {
            return true;
        }

        [$kind, $name] = array_pad(explode('.', $key, 2), 2, '');

        return match ($kind) {
            'done', 'shown' => in_array($name, self::HINTS, true),
            'check' => in_array($name, self::STEPS, true),
            default => false,
        };
    }
}
