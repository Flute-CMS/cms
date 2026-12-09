<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Revisions\FrozenSite;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteSnapshot;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;
use Flute\Core\Theme\ThemePreview;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Three surfaces on one route: `?studio=1` is the editor shell, `?studio=canvas` the page inside its iframe, anything else the live site.
 */
final class StudioInjector
{
    public const PRIORITY = 10;

    public const PARAM = 'studio';

    public const SHELL = 'shell';

    public const CANVAS = 'canvas';

    /** The block palette's preview sheet: the page's own head, every block type rendered once. */
    public const PALETTE = 'palette';

    /** The draft on the live site, no editor chrome; it follows the editor from page to page (session). */
    public const PREVIEW = 'preview';

    /** `?studio=off` ends a preview. */
    public const OFF = 'off';

    /** htmx requests from inside the canvas carry the mode here: their URLs have no `?studio=`. */
    public const HEADER = 'X-Flute-Studio';

    private const SESSION = 'studio.preview';

    public const MARKER = 'data-studio-panel';

    public const I18N_META = 'flute-i18n-rev';

    private const SKIPPED_PREFIXES = ['/admin', '/api', '/live', '/install', '/wire'];

    /** Work tools with their own action bar: the launcher would sit over it, and nothing there is Studio content. */
    private const NO_LAUNCHER = ['/staff'];

    public static function onResponse(ResponseEvent $event): void
    {
        try {
            self::apply($event->getResponse());
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('Studio injection skipped: ' . $e->getMessage());
            }
        }
    }

    /** A redirect inside a preview (`/forum/p/1` → topic) would otherwise drop the `studio*` params and show the live theme. */
    private static function keepOnRedirect(RedirectResponse $response): void
    {
        $target = $response->getTargetUrl();
        $host = parse_url($target, PHP_URL_HOST);
        if (is_string($host) && $host !== request()->getHost()) {
            return;
        }

        $response->setTargetUrl(self::keepPreview($target, request()->query->all()));
    }

    /** @param array<array-key, mixed> $query */
    public static function keepPreview(string $url, array $query): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $present);
        $missing = array_diff_key(
            array_filter(
                $query,
                static fn(mixed $value, int|string $key): bool => (
                    is_string($value)
                    && ( $key === self::PARAM || str_starts_with((string) $key, self::PARAM . '_') )
                ),
                ARRAY_FILTER_USE_BOTH,
            ),
            $present,
        );

        if ($missing === []) {
            return $url;
        }

        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return (
            $base
            . ( str_contains($base, '?') ? '&' : '?' )
            . http_build_query($missing)
            . ( $fragment === null ? '' : '#' . $fragment )
        );
    }

    /** `1` asks for the shell, `canvas` for the page that lives inside it, `palette` for block previews. */
    public static function modeOf(string $value): string
    {
        return match ($value) {
            '1' => self::SHELL,
            self::CANVAS => self::CANVAS,
            self::PALETTE => self::PALETTE,
            self::PREVIEW => self::PREVIEW,
            default => '',
        };
    }

    /**
     * `?studio=` wins, then the canvas header (htmx inside the canvas), then this editor's draft preview: navigations keep it.
     * Only an editor's own session holds the preview; anyone else gets the plain query value.
     *
     * @mago-ignore analysis:mixed-method-access — session() is the container's untyped helper
     */
    public static function requested(): string
    {
        $value = self::param();

        if ($value === '' && function_exists('request')) {
            $header = (string) request()->headers->get(self::HEADER, '');
            $value = $header === self::CANVAS ? $header : '';
        }

        if (is_cli() || !function_exists('session') || !StudioThemeSurface::isEditor()) {
            return $value === self::OFF ? '' : $value;
        }

        if ($value === self::PREVIEW) {
            session()->set(self::SESSION, true);
        } elseif ($value === self::OFF) {
            session()->remove(self::SESSION);

            return '';
        } elseif ($value === '' && session()->get(self::SESSION) === true) {
            return self::PREVIEW;
        }

        return $value;
    }

    public static function previewUrl(): string
    {
        return self::urlOf(self::path(), self::query(), self::PREVIEW);
    }

    /** The page being edited as the site shows it: no editor or draft-theme parameters. */
    public static function pageUrl(): string
    {
        $query = array_filter(
            self::query(),
            static fn($key) => !str_starts_with((string) $key, 'studio'),
            ARRAY_FILTER_USE_KEY,
        );

        return self::urlOf(self::path(), $query, 'raw');
    }

    /** The live page again: the preview ends (`?studio=off`, stripped from the address bar by the pill), on the active theme. */
    public static function exitPreviewUrl(): string
    {
        $query = self::query();
        unset($query[ThemePreview::PARAM], $query[ThemePreview::FRAME_PARAM]);
        $query[self::PARAM] = self::OFF;

        return self::urlOf(self::path(), $query, 'raw');
    }

    /** @param array<string, mixed> $query */
    public static function urlOf(string $path, array $query, string $mode): string
    {
        if ($mode !== 'raw') {
            $query[self::PARAM] = $mode === self::SHELL ? '1' : $mode;
        }

        if ($mode === '') {
            unset($query[self::PARAM]);
        }

        $tail = http_build_query($query);

        return ( $path === '' ? '/' : $path ) . ( $tail === '' ? '' : '?' . $tail );
    }

    public static function canvasUrl(): string
    {
        return self::urlOf(self::path(), self::query(), self::CANVAS);
    }

    public static function paletteUrl(): string
    {
        return self::urlOf(self::path(), self::query(), self::PALETTE);
    }

    public static function shellUrl(): string
    {
        return self::urlOf(self::path(), self::query(), self::SHELL);
    }

    public static function skipped(string $path): bool
    {
        if (str_starts_with($path, '/_')) {
            return true;
        }

        foreach (self::SKIPPED_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /** Draft markup: never indexed, never held by a shared cache. */
    public static function seal(Response $response): void
    {
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private static function apply(Response $response): void
    {
        if (is_cli() || !is_installed()) {
            return;
        }

        if ($response instanceof RedirectResponse) {
            self::keepOnRedirect($response);

            return;
        }

        $type = (string) $response->headers->get('Content-Type', 'text/html');
        if ($type !== '' && !str_contains($type, 'text/html')) {
            return;
        }

        if (self::skipped(self::path())) {
            return;
        }

        $content = $response->getContent();
        if (!is_string($content) || stripos($content, '</html>') === false || str_contains($content, self::MARKER)) {
            return;
        }

        $editor = $response->getStatusCode() === 200 && StudioThemeSurface::isEditor();
        // A free address opens only the shell, which offers to create the page there; any other mode stays a 404.
        $missing = !$editor && self::modeOf(self::param()) === self::SHELL && StudioMissingPage::of($response) !== null;
        $state = $editor || $missing ? app(SkinEditor::class)->state() : null;
        $mode = $missing ? self::SHELL : ( $editor ? self::modeOf(self::requested()) : '' );

        // The shell is the editor's own chrome: no site skin, no site CSS (the canvas iframe carries those); 200 on a free address too.
        if ($mode === self::SHELL && $state !== null) {
            self::seal($response->setStatusCode(200));
            $shell = StudioShellGate::fetched(request()) ? null : StudioChrome::shell($state, self::canvasUrl());
            $response->setContent($shell ?? StudioShellGate::navigate($response, self::shellUrl()));

            return;
        }

        $head = self::head($state);

        if ($mode === self::PALETTE) {
            self::seal($response);
            $response->setContent(StudioPalettePreview::page($content, $head));

            return;
        }

        $content = self::insert($content, '</head>', $head, false);
        $site = self::site();

        if ($site instanceof FrozenSite || $mode === self::CANVAS || $mode === self::PREVIEW) {
            self::seal($response);
        }

        // A swapped-in page lands in a document that already carries the chrome below: the stylesheets and
        // scripts it brings would be appended to <body> again on every navigation.
        if (request()->htmx()->omitsLayoutShell()) {
            $response->setContent($content);

            return;
        }

        if ($site instanceof FrozenSite) {
            $bar = view('studio::site.frozen-bar', ['site' => $site])->render();
            $bar .= $site->shared ? \Flute\Core\Modules\Studio\Comments\SharedComments::html() : '';
            $content = self::insert($content, '</body>', $bar, true);
        } elseif ($mode === self::CANVAS) {
            $texts = app(\Flute\Core\Modules\Studio\Texts\TranslationKeyRecorder::class)->script(
                translation()->getLocale(),
            );
            $content = self::insert($content, '</body>', $texts . StudioChrome::canvas(), true);
        } elseif ($mode === self::PREVIEW) {
            $content = self::insert($content, '</body>', StudioChrome::preview(), true);
        } elseif ($editor && !in_array(self::path(), self::NO_LAUNCHER, true)) {
            $content = self::insert($content, '</body>', StudioChrome::launcher(), true);
        } elseif (self::param() === '1' && !user()->isLoggedIn()) {
            $content = self::insert($content, '</body>', StudioShellGate::loginPrompt(), true);
        }

        // Last in the body: the canvas scripts above it already listen for its errors.
        $response->setContent(self::insert($content, '</body>', self::siteScript($site), true));
    }

    private static function head(?array $state): string
    {
        $site = self::site();

        return self::skinHead($site, $state) . self::siteCss($site) . self::textsRevision($site);
    }

    /** Client translation caches key on this, so a published text override reaches `translate()` too. */
    private static function textsRevision(SiteSnapshot $site): string
    {
        $texts = $site->layer(TextOverrides::LAYER);

        // Always emitted: without it the canvas (draft texts) and the live site would
        // share one unversioned localStorage key and a draft string would leak to the site.
        $rev = ( $site instanceof DraftSite ? 'd' : 'p' ) . substr(md5(serialize($texts)), 0, 12);

        return '<meta name="' . self::I18N_META . '" content="' . $rev . '">';
    }

    /** @mago-ignore analysis:mixed-method-access,mixed-return-statement */
    private static function site(): SiteSnapshot
    {
        return app(SiteView::class)->current();
    }

    /** @mago-ignore analysis:mixed-method-access,mixed-return-statement */
    private static function sheet(array $theme): ?string
    {
        $skins = app(SkinPublisher::class);

        // A draft seen frozen has no hash yet, a layer sealed under another theme names a stale one.
        return $skins->url($theme === [] ? $theme : $skins->current($theme));
    }

    /**
     * No per-response values here: the theme's head merge appends any head element that is not identical, so a nonce grew it on every merge.
     */
    public static function skinHead(SiteSnapshot $site, ?array $state): string
    {
        if ($state !== null && $site instanceof DraftSite) {
            return (
                '<style data-studio-draft>'
                . app(SkinCompiler::class)->css($state['values'], $state['decor'])
                . '</style>'
            );
        }

        $theme = $site->layer('theme');
        $url = is_array($theme) ? self::sheet($theme) : null;

        return $url === null ? '' : '<link rel="stylesheet" href="' . e($url) . '" data-studio-skin>';
    }

    /** Site-wide custom CSS, emitted last so it wins over the skin. */
    private static function siteCss(SiteSnapshot $site): string
    {
        $css = $site->layer('css');

        if (!is_string($css) || $css === '') {
            return '';
        }

        $clean = CustomCssSanitizer::rendered($css, CustomCssSanitizer::MAX_SITE, memo: $site instanceof PublishedSite);

        return $clean === '' ? '' : '<style data-studio-custom-css>' . $clean . '</style>';
    }

    /**
     * The owner's script: visitors and non-owners get the published copy, never the draft file's address.
     * A frozen view runs none.
     *
     * @param bool|null $owner null = ask the signed-in user
     */
    public static function siteScript(SiteSnapshot $site, ?bool $owner = null): string
    {
        // A swapped-in page (the layout shell omitted) lands in a document that already runs the script.
        if ($site instanceof FrozenSite || function_exists('request') && request()->htmx()->omitsLayoutShell()) {
            return '';
        }

        $script = $site instanceof DraftSite && !( $owner ?? self::ownsScripts() )
            ? $site->live(SiteScript::LAYER)
            : $site->layer(SiteScript::LAYER);

        try {
            return is_string($script) ? SiteScript::tag($script) : '';
        } catch (\RuntimeException $e) {
            // An unwritable assets directory costs the script, not the skin and CSS of the same response.
            logs()->warning('Studio: site script not emitted — ' . $e->getMessage());

            return '';
        }
    }

    private static function ownsScripts(): bool
    {
        try {
            return (bool) user()->can(SiteScript::PERMISSION);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function path(): string
    {
        return function_exists('request') ? ( request()->getPathInfo() ?: '/' ) : '/';
    }

    /** @return array<string, mixed> */
    private static function query(): array
    {
        return function_exists('request') ? request()->query->all() : [];
    }

    private static function param(): string
    {
        $value = self::query()[self::PARAM] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private static function insert(string $content, string $tag, string $html, bool $last): string
    {
        if ($html === '') {
            return $content;
        }

        $position = $last ? strripos($content, $tag) : stripos($content, $tag);

        return $position === false ? $content : substr($content, 0, $position) . $html . substr($content, $position);
    }
}
