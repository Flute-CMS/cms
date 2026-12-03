<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Support;

/** Keeps only what differs from how a command ships. */
final class BotCommandSettings
{
    public const STALE = 'bots.menu.stale';

    /** @param array<string, mixed> $changes null removes the override */
    public static function change(string $key, array $changes): void
    {
        $commands = (array) config('bots.commands', []);
        $current = is_array($commands[$key] ?? null) ? $commands[$key] : [];

        foreach ($changes as $field => $value) {
            if ($value === null || $value === [] || $value === '') {
                unset($current[$field]);
            } else {
                $current[$field] = $value;
            }
        }

        if ($current === []) {
            unset($commands[$key]);
        } else {
            $commands[$key] = $current;
        }

        config()->set('bots.commands', $commands);
        config()->saveOne('bots');
        self::stale();
    }

    /** @param list<string> $keys */
    public static function greeting(array $keys): void
    {
        config()->set('bots.greeting', array_values(array_unique($keys)));
        config()->saveOne('bots');
        self::stale();
    }

    public static function stale(): void
    {
        cache()->set(self::STALE, true);
    }

    public static function isStale(): bool
    {
        return cache()->get(self::STALE, false) === true;
    }

    public static function synced(): void
    {
        cache()->delete(self::STALE);
    }
}
