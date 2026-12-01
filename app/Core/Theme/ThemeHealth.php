<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Cache\Contracts\CacheInterface;
use Illuminate\View\ViewException;

/**
 * Watches a freshly activated theme and reverts to the previous one if its own files keep throwing for visitors.
 */
final class ThemeHealth
{
    public const LIMIT = 3;

    public const WINDOW = 600;

    private const KEY = 'flute.theme.health.v1';

    /** True while the switch-back itself activates a theme: that activation is not a new watch. */
    private static bool $reverting = false;

    /**
     * @param null|\Closure(string $previous, string $theme): void $revert
     */
    public function __construct(
        private readonly ?CacheInterface $cache = null,
        private readonly ?\Closure $revert = null,
    ) {
    }

    /**
     * Called by every activation ({@see ThemeActions}) right after `$theme` replaced `$previous`.
     * The default theme is the way back and is never watched.
     */
    public function arm(string $previous, string $theme): void
    {
        try {
            if (self::$reverting || $previous === $theme || $theme === ThemeManager::DEFAULT_THEME) {
                $this->cache()->delete(self::KEY);

                return;
            }

            $this->cache()->set(
                self::KEY,
                ['previous' => $previous, 'theme' => $theme, 'until' => time() + self::WINDOW, 'count' => 0],
                self::WINDOW,
            );
        } catch (\Throwable $e) {
            self::warn('theme.health: ' . $e->getMessage());
        }
    }

    /** Runs inside a failing request: never throws. Previews and the server's own check are not visitors. */
    public static function failed(\Throwable $exception): void
    {
        if (ThemePreview::applied() === null) {
            ( new self() )->report($exception);
        }
    }

    public function report(\Throwable $exception): void
    {
        try {
            if (!self::under($exception, 'app/Themes/')) {
                return;
            }

            $state = $this->cache()->get(self::KEY);

            if (!is_array($state) || !is_string($state['theme'] ?? null) || !is_string($state['previous'] ?? null)) {
                return;
            }

            $left = ( is_int($state['until'] ?? null) ? $state['until'] : 0 ) - time();

            if ($left <= 0) {
                $this->cache()->delete(self::KEY);

                return;
            }

            // ponytail: matched against the armed key only; a theme activated since by another route leaves this
            // watch on the old one until the window ends. Disarm on ThemeActivated if that ever misfires.
            if (!self::under($exception, 'app/Themes/' . $state['theme'] . '/')) {
                return;
            }

            // ponytail: get/set, no atomic increment in the cache contract; a race costs one extra error before the revert
            $state['count'] = ( is_int($state['count'] ?? null) ? $state['count'] : 0 ) + 1;

            if ($state['count'] < self::LIMIT) {
                $this->cache()->set(self::KEY, $state, $left);

                return;
            }

            $this->cache()->delete(self::KEY);
            ( $this->revert ?? self::revert(...) )($state['previous'], $state['theme']);
        } catch (\Throwable $e) {
            self::warn('theme.health: ' . $e->getMessage());
        }
    }

    /**
     * Reads only the `(View: <path>)` suffix the engine appends: the rest may repeat visitor input.
     */
    private static function under(\Throwable $exception, string $needle): bool
    {
        for ($e = $exception; $e !== null; $e = $e->getPrevious()) {
            $inner = $e->getPrevious()?->getMessage();
            $named = $e instanceof ViewException && $inner !== null && str_starts_with($e->getMessage(), $inner)
                ? substr($e->getMessage(), strlen($inner))
                : '';

            if (str_contains(str_replace('\\', '/', $e->getFile() . "\n" . $named), $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function revert(string $previous, string $theme): void
    {
        self::$reverting = true;

        try {
            $actions = app(ThemeActions::class);

            try {
                $actions->activateTheme($previous);
            } catch (\Throwable $e) {
                self::warn("theme.health: '{$previous}' could not be restored: " . $e->getMessage());
                $previous = ThemeManager::DEFAULT_THEME;

                try {
                    $actions->activateTheme($previous);
                } catch (\Throwable $e) {
                    self::warn(
                        "theme.health: '{$previous}' could not be activated, rows are switched directly: "
                            . $e->getMessage(),
                    );
                    self::force();
                }
            }
        } finally {
            self::$reverting = false;
        }

        self::warn("theme.reverted: '{$theme}' kept failing after activation, '{$previous}' is active again");
        self::notify($previous, $theme);
    }

    /**
     * Last resort when no activation goes through (its events, caches or the row itself throw): the rows say
     * «standard», so the next request renders it. Never leaves the failing theme live.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access — Cycle DBAL sits outside the analysed sources
     */
    private static function force(): void
    {
        $themes = db()->table('themes');
        $themes->update(['status' => ThemeManager::DISABLED], ['status' => ThemeManager::ACTIVE])->run();
        $themes->update(['status' => ThemeManager::ACTIVE], ['key' => ThemeManager::DEFAULT_THEME])->run();

        try {
            ThemeCacheKeys::flushAll();
        } catch (\Throwable $e) {
            self::warn('theme.health: theme caches were not flushed: ' . $e->getMessage());
        }
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-argument,mixed-array-access — Cycle DBAL sits outside the analysed sources */
    private static function notify(string $previous, string $theme): void
    {
        try {
            $ids = array_column(
                db()
                    ->select('ur.user_id')
                    ->distinct()
                    ->from('user_roles AS ur')
                    ->innerJoin('role_permissions', 'rp')
                    ->on('rp.role_id', 'ur.role_id')
                    ->innerJoin('permissions', 'p')
                    ->on('p.id', 'rp.permission_id')
                    ->where('p.name', 'IN', new Parameter(['admin.boss']))
                    ->fetchAll(),
                'user_id',
            );

            // Written from a visitor's request: the site's default language, not the visitor's.
            $locale = is_string(config('lang.locale')) ? config('lang.locale') : null;

            notification()->createTextNotificationsForUserIds(
                $ids,
                __('def.theme_reverted_title', [], $locale),
                __('def.theme_reverted', ['theme' => $theme, 'previous' => $previous], $locale),
            );
        } catch (\Throwable $e) {
            self::warn('theme.health notice: ' . $e->getMessage());
        }
    }

    private static function warn(string $message): void
    {
        if (function_exists('logs')) {
            logs()->warning($message);
        }
    }

    private function cache(): CacheInterface
    {
        return $this->cache ?? cache();
    }
}
