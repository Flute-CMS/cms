<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Template\TemplateRenderTiming;

/**
 * Renders a request with a theme that is NOT the site's active one: for an editor with `sections.theme` inside Studio's scope
 * (`?studio_theme=` on the view itself, or its Referer for canvas re-renders), for the server's own check (signed header, app.key),
 * and on a demonstration site (`app.demo`) for a visitor who picked an installed theme ({@see VISITOR_COOKIE}).
 * A previewed response is `no-store` and never enters the anonymous page cache. Resident workers
 * (`FLUTE_WORKER`) boot the template once, so there is no preview there.
 *
 * @mago-ignore analysis:mixed-property-type-coercion,non-existent-constant,mixed-argument,mixed-method-access,mixed-assignment
 */
final class ThemePreview
{
    public const CHECK_HEADER = 'X-Flute-Theme-Check';

    public const THEME_HEADER = 'X-Flute-Theme';

    public const ERROR_HEADER = 'X-Flute-Theme-Error';

    /** Check responses only: the top-level views the request rendered, comma-separated, in render order. */
    public const VIEWS_HEADER = 'X-Flute-Theme-Views';

    private const VIEWS_MAX = 40;

    public const RIGHT = 'sections.theme';

    public const KEY_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D';

    /** The per-view switch: the canvas URL carries it (the Studio editor). */
    public const PARAM = 'studio_theme';

    /** The visitor's own pick on a demonstration site; any visitor may set it, so only an installed theme is honoured. */
    public const VISITOR_COOKIE = 'visitor_theme';

    /** The per-view frame settings (see frame()). */
    public const FRAME_PARAM = 'studio_frame';

    /** A preview asked for by Flute AI waits this long for the editor's tab to pick it up. */
    private const TTL = 600;

    private const CHECK_TTL = 120;

    /** @var null|\Closure(): bool */
    private static ?\Closure $scope = null;

    private static ?string $applied = null;

    private static bool $checking = false;

    private static bool $replaces = false;

    /** Which requests an editor's preview may apply to (Studio registers it). */
    public static function scopeTo(\Closure $scope): void
    {
        self::$scope = $scope;
    }

    /**
     * The theme to render this request with instead of `$active`, or null.
     *
     * @param \Closure(string): bool $exists whether a theme folder with a theme.json exists
     * @param null|\Closure(string): bool $installed whether the theme is installed (active or switched off)
     */
    public static function resolve(string $active, \Closure $exists, ?\Closure $installed = null): ?string
    {
        self::$applied = null;
        self::$checking = false;
        self::$replaces = false;

        if (is_cli() || defined('FLUTE_WORKER') && FLUTE_WORKER === true) {
            return null;
        }

        try {
            if (is_admin_path()) {
                return null;
            }

            $key = self::fromCheck(request()->headers->get(self::CHECK_HEADER));
            $checking = $key !== null;
            $key ??= self::fromEditor() ?? self::fromVisitor($installed);
        } catch (\Throwable) {
            return null;
        }

        // The server's own check may ask for the active theme too: it renders as it is, but answers like a check.
        if ($key === null || !$exists($key) || $key === $active && !$checking) {
            return null;
        }

        self::$applied = $key;
        self::$checking = $checking;
        events()->addListener(ResponseEvent::NAME, [self::class, 'onResponse']);

        self::$replaces = $key !== $active;

        return self::$replaces ? $key : null;
    }

    /** The request renders a theme other than the active one. */
    public static function replacesActive(): bool
    {
        return self::$replaces;
    }

    /** True while the server renders a theme for `theme_check`: errors then carry {@see ERROR_HEADER}. */
    public static function checking(): bool
    {
        return self::$checking;
    }

    public static function applied(): ?string
    {
        return self::$applied;
    }

    public static function onResponse(ResponseEvent $event): void
    {
        if (self::$applied === null) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set(self::THEME_HEADER, self::$applied);
        $headers->set('Cache-Control', 'no-store, private');

        if (self::$checking) {
            $views = array_filter(
                array_map('strval', array_keys(TemplateRenderTiming::all())),
                static fn(string $view): bool => preg_match('/^[\w.:\/-]+$/', $view) === 1,
            );
            $headers->set(self::VIEWS_HEADER, implode(',', array_slice($views, 0, self::VIEWS_MAX)));
        }
    }

    /** One line for {@see ERROR_HEADER}: message and the file it came from, paths relative to the site. */
    public static function describe(\Throwable $e): string
    {
        $root = defined('BASE_PATH') ? (string) BASE_PATH : '';
        // A view error already names its Blade file (once per nesting level); the compiled file says nothing.
        $message = (string) preg_replace('/(\(View: [^)]+\))(?:\s*\1)+/', '$1', $e->getMessage());
        $text = str_contains($message, '(View: ') ? $message : $message . ' @ ' . $e->getFile() . ':' . $e->getLine();
        $text = $root !== '' ? str_replace($root, '', $text) : $text;

        return mb_substr((string) preg_replace('/\s+/', ' ', $text), 0, 600);
    }

    /**
     * The theme Flute AI handed to this user's Studio tab, or null. Nothing renders from it.
     */
    public static function stored(int $userId): ?string
    {
        $key = self::handOff($userId)['key'] ?? null;

        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1 ? $key : null;
    }

    /** The frame settings handed off with {@see stored()}, as a {@see FRAME_PARAM} value ('' = none). */
    public static function storedFrame(int $userId): string
    {
        $frame = self::handOff($userId)['frame'] ?? '';

        return is_string($frame) ? self::frameParam(self::parseFrame($frame)) : '';
    }

    /** The AI run that handed the theme off ('' = any tab of the user may take it). */
    public static function storedRun(int $userId): string
    {
        $run = self::handOff($userId)['run'] ?? '';

        return is_string($run) ? $run : '';
    }

    /**
     * Null clears the hand-off. `$run` binds it to the Studio tab whose assistant made it: a second tab of the
     * same user (its own assistant writing meanwhile) must not take it.
     *
     * @param array<array-key, mixed> $frame
     */
    public static function store(int $userId, ?string $key, array $frame = [], string $run = ''): void
    {
        if ($key === null) {
            cache()->delete(self::cacheKey($userId));

            return;
        }

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("'{$key}' is not a theme key");
        }

        cache()->set(
            self::cacheKey($userId),
            ['key' => $key, 'frame' => self::frameParam($frame), 'run' => mb_substr($run, 0, 64)],
            self::TTL,
        );
    }

    /** @return array<array-key, mixed> */
    private static function handOff(int $userId): array
    {
        try {
            $value = cache()->get(self::cacheKey($userId));
        } catch (\Throwable) {
            return [];
        }

        return is_array($value) ? $value : ( is_string($value) ? ['key' => $value] : [] );
    }

    /** Header value that makes one request of this install render `$key` (see {@see resolve()}). */
    public static function checkToken(string $key, ?int $now = null): string
    {
        $expires = ( $now ?? time() ) + self::CHECK_TTL;

        return $key . '.' . $expires . '.' . self::sign($key, $expires);
    }

    public static function fromCheck(#[\SensitiveParameter] ?string $token, ?int $now = null): ?string
    {
        if ($token === null || $token === '' || substr_count($token, '.') !== 2) {
            return null;
        }

        [$key, $expires, $signature] = explode('.', $token);
        $now ??= time();

        if (
            preg_match(self::KEY_PATTERN, $key) !== 1
            || !ctype_digit($expires)
            || (int) $expires < $now
            || (int) $expires > ( $now + self::CHECK_TTL )
            || !hash_equals(self::sign($key, (int) $expires), $signature)
        ) {
            return null;
        }

        return $key;
    }

    private static function fromEditor(): ?string
    {
        if (self::$scope === null || ( self::$scope )() !== true) {
            return null;
        }

        $key = self::fromUrl();

        return $key !== null && user()->getCurrentUser() !== null && user()->can(self::RIGHT) ? $key : null;
    }

    /** @param null|\Closure(string): bool $installed */
    public static function fromVisitor(?\Closure $installed): ?string
    {
        if ($installed === null || config('app.demo') !== true) {
            return null;
        }

        $key = request()->cookies->get(self::VISITOR_COOKIE);

        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1 && $installed($key) ? $key : null;
    }

    /**
     * The theme one view asked for via `?studio_theme=`: never user- or session-wide, so other tabs keep the active theme.
     */
    private static function fromUrl(): ?string
    {
        $key = self::fromView(self::PARAM);

        return $key !== null && preg_match(self::KEY_PATTERN, $key) === 1 ? $key : null;
    }

    private static function fromView(string $param): ?string
    {
        $value = request()->query->get($param);

        if (!is_string($value) || $value === '') {
            $referer = (string) request()->headers->get('Referer', '');
            $host = parse_url($referer, PHP_URL_HOST);
            parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
            $value = is_string($host) && strcasecmp($host, (string) request()->getHost()) === 0
                ? $query[$param] ?? null
                : null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Frame settings this one Studio view shows instead of the shared draft: `?studio_frame=header.layout:side`.
     *
     * @return array<string, string>
     */
    public static function frame(): array
    {
        try {
            if (is_cli() || defined('FLUTE_WORKER') && FLUTE_WORKER === true || is_admin_path()) {
                return [];
            }

            $raw = self::fromView(self::FRAME_PARAM);

            if ($raw === null || self::$scope === null || ( self::$scope )() !== true) {
                return [];
            }

            if (user()->getCurrentUser() === null || !user()->can(self::RIGHT)) {
                return [];
            }
        } catch (\Throwable) {
            return [];
        }

        return self::parseFrame($raw);
    }

    /** @return array<string, string> `k:v;k:v` → [k => v], at most 8, anything malformed dropped */
    public static function parseFrame(string $raw): array
    {
        $frame = [];

        foreach (array_slice(explode(';', $raw), 0, 8) as $pair) {
            [$key, $value] = array_pad(explode(':', $pair, 2), 2, '');

            if (
                preg_match('/^[a-z][a-z0-9.-]{0,60}$/', $key) === 1
                && preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $value) === 1
            ) {
                $frame[$key] = $value;
            }
        }

        return $frame;
    }

    /**
     * @param array<array-key, mixed> $frame
     */
    public static function frameParam(array $frame): string
    {
        $pairs = [];

        foreach ($frame as $key => $value) {
            $value = is_bool($value) ? ( $value ? 'true' : 'false' ) : ( is_scalar($value) ? (string) $value : '' );
            $pairs[] = $key . ':' . $value;
        }

        $clean = self::parseFrame(implode(';', $pairs));

        return implode(';', array_map(
            static fn(string $k, string $v): string => "{$k}:{$v}",
            array_keys($clean),
            $clean,
        ));
    }

    private static function sign(string $key, int $expires): string
    {
        $secret = (string) config('app.key');

        if ($secret === '') {
            throw new \RuntimeException('app.key is empty');
        }

        return hash_hmac('sha256', "theme-check|{$key}|{$expires}", $secret);
    }

    private static function cacheKey(int $userId): string
    {
        return 'flute.theme.preview.' . $userId;
    }
}
