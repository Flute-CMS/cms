<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Services;

/**
 * Admin actions the ⌘K palette can run; packages and modules register their own.
 *
 * An action is one of: a client action id (dispatched as `flute:palette.action`,
 * handled by shell chrome), an `href` (a screen that does the job — a wizard,
 * a form), or a `tip` (text to put in the palette, e.g. "@ " to pick a player
 * first). `permission` hides it from admins who cannot use it. `home` above zero also puts the
 * action among the quick actions of the admin home, lowest first; an action that needs a record picked is not one.
 */
final class AdminActionsRegistry
{
    /** @var array<string, array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string, home: int}> */
    protected static array $actions = [];

    public static function register(
        string $key,
        string $title,
        string $icon,
        string $clientAction = '',
        string $keywords = '',
        string $href = '',
        string $permission = 'admin',
        string $tip = '',
        int $home = 0,
    ): void {
        self::$actions[$key] = [
            'key' => $key,
            'title' => $title,
            'icon' => $icon,
            'action' => $clientAction,
            'keywords' => $keywords,
            'href' => $href,
            'permission' => $permission,
            'tip' => $tip,
            'home' => $home,
        ];
    }

    public static function has(string $key): bool
    {
        return isset(self::$actions[$key]);
    }

    /**
     * @return array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string, home: int}|null
     */
    public static function get(string $key): ?array
    {
        return self::$actions[$key] ?? null;
    }

    /**
     * @return list<array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string, home: int}>
     */
    public static function all(): array
    {
        return array_values(self::$actions);
    }

    /**
     * @param callable(string):bool $can
     * @return list<array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string, home: int}>
     */
    public static function allowed(callable $can): array
    {
        return array_values(array_filter(self::$actions, static function (array $a) use ($can): bool {
            try {
                return $can($a['permission']);
            } catch (\Throwable) {
                return false;
            }
        }));
    }

    /**
     * @param callable(string):bool $can
     * @return list<array{key: string, title: string, icon: string, action: string, keywords: string, href: string, permission: string, tip: string, home: int}>
     */
    public static function home(callable $can): array
    {
        $actions = array_filter(self::allowed($can), static fn(array $a): bool => $a['home'] > 0 && $a['tip'] === '');
        usort($actions, static fn(array $a, array $b): int => $a['home'] <=> $b['home']);

        return $actions;
    }
}
