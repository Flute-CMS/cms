<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Events\ResponseEvent;
use Throwable;

/**
 * Stylesheets belonging to one extension (a module's `loadScss`): sent only on pages where its views render.
 * A full page gets them in place of MARKER; an htmx answer, or a fetch sending HEADER itself, lists `id=url` pairs in HEADER
 * for scoped-styles.js.
 */
final class ScopedStyles
{
    public const MARKER = '<!--flute:scoped-styles-->';

    public const HEADER = 'X-Flute-Styles';

    /** @var array<string, list<string>> scope root (a directory) => SCSS files, in registration order */
    private static array $sheets = [];

    /** @var array<string, string> view namespace => scope root */
    private static array $namespaces = [];

    /** @var array<string, string> view name => scope key, for scopes named by their views rather than a directory */
    private static array $views = [];

    /** @var array<string, true> scopes whose views rendered in this request */
    private static array $used = [];

    /** Both paths come resolved (`ModuleLayout`): this runs for every sheet of every module on every request. */
    public static function register(string $root, string $scssPath): void
    {
        $root = self::directory($root);
        $scssPath = str_replace('\\', '/', $scssPath);

        if (!in_array($scssPath, self::$sheets[$root] ?? [], true)) {
            self::$sheets[$root][] = $scssPath;
        }
    }

    /**
     * A scope of plain CSS (a kit component family) needed wherever one of these views renders — by name, so a
     * theme's copy of the view counts too.
     *
     * @param list<string> $viewNames
     * @param list<string> $cssFiles
     */
    public static function registerViews(string $scope, array $viewNames, array $cssFiles): void
    {
        self::$sheets[$scope] = array_map(self::file(...), $cssFiles);
        foreach ($viewNames as $view) {
            self::$views[$view] = $scope;
        }
    }

    /** The root comes resolved, as in register(). */
    public static function alias(string $namespace, string $root): void
    {
        self::$namespaces[$namespace] = self::directory($root);
    }

    public static function isScoped(string $scssPath): bool
    {
        if (self::$sheets === []) {
            return false;
        }

        $scssPath = self::file($scssPath);
        if (str_starts_with($scssPath, self::file(self::entryDirectory()))) {
            return true;
        }

        foreach (self::$sheets as $paths) {
            if (in_array($scssPath, $paths, true)) {
                return true;
            }
        }

        return false;
    }

    public static function seen(string $name, string $path): void
    {
        if (isset(self::$views[$name])) {
            self::$used[self::$views[$name]] = true;

            return;
        }

        $separator = strpos($name, '::');
        if ($separator !== false && isset(self::$namespaces[$namespace = substr($name, 0, $separator)])) {
            self::$used[self::$namespaces[$namespace]] = true;

            return;
        }

        foreach (self::$sheets as $root => $_) {
            if (str_starts_with(str_replace('\\', '/', $path), $root)) {
                self::$used[$root] = true;

                return;
            }
        }
    }

    /** @return array<string, string> scope id => URL of its compiled sheet, for the scopes this request used */
    public static function urls(TemplateAssets $assets): array
    {
        $urls = [];

        foreach (self::$sheets as $root => $paths) {
            if (!isset(self::$used[$root])) {
                continue;
            }

            $id = substr(sha1($root), 0, 10);
            $url = self::sheetUrl($assets, $root, $paths);
            if ($url !== null) {
                $urls[$id] = $url;
            }
        }

        return $urls;
    }

    public static function warmup(TemplateAssets $assets): void
    {
        foreach (self::$sheets as $root => $paths) {
            try {
                self::sheetUrl($assets, $root, $paths);
            } catch (Throwable $e) {
                logs('templates')->warning('Scoped style warmup failed: ' . $e->getMessage());
            }
        }
    }

    /** @param list<string> $paths */
    private static function sheetUrl(TemplateAssets $assets, string $root, array $paths): ?string
    {
        if (str_ends_with($paths[0] ?? '', '.css')) {
            return $assets->bundleFiles($paths);
        }

        $tags = $assets->compileSheet(self::entry($root, $paths));

        return preg_match('/href="([^"]+)" rel="stylesheet"/', $tags, $match) === 1 ? $match[1] : null;
    }

    /**
     * A full page takes its scopes as one bundled sheet (one render-blocking request, not one per module); the
     * scope ids on it tell `scoped-styles.js` what an htmx answer no longer has to load.
     *
     * @param array<string, string> $urls
     */
    public static function tag(array $urls, TemplateAssets $assets): string
    {
        if ($urls === []) {
            return '';
        }

        $href = count($urls) === 1 ? reset($urls) : $assets->bundleSheets(array_values($urls)) ?? null;
        if ($href === null) {
            return implode("\n", array_map(
                static fn(string $id, string $url): string => self::link($url, $id),
                array_keys($urls),
                $urls,
            ));
        }

        return self::link($href, implode(' ', array_keys($urls)));
    }

    public static function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $content = $response->getContent();

        if (
            !is_string($content) || !str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'html')
        ) {
            return;
        }

        // An htmx answer is merged into a page that already has some of these: the client loads what is missing.
        $hasMarker = str_contains($content, self::MARKER);
        $htmx = request()->htmx()->isHtmxRequest() || request()->headers->has(self::HEADER);
        if (!$hasMarker && ( self::$used === [] || !$htmx )) {
            return;
        }
        $links = '';

        try {
            $assets = app(TemplateAssets::class);
            $urls = self::$used === [] ? [] : self::urls($assets);
            if (!$htmx) {
                $links = self::tag($urls, $assets);
            }
        } catch (Throwable $e) {
            logs('templates')->warning('Scoped styles: ' . $e->getMessage());
            $urls = [];
        }

        // Only a layout that asks for them gets them: the admin, the Studio shell and other documents that render
        // a module's or the kit's views style those views themselves.
        if ($hasMarker) {
            $response->setContent(str_replace(self::MARKER, $links, $content));
        }

        if ($htmx && $urls !== []) {
            $response->headers->set(self::HEADER, implode(' ', array_map(
                static fn(string $id, string $url): string => $id . '=' . $url,
                array_keys($urls),
                $urls,
            )));
        }
    }

    private static function link(string $url, string $scopes): string
    {
        return (
            '<link rel="stylesheet" href="'
            . htmlspecialchars($url, ENT_QUOTES)
            . '" data-scoped-style="'
            . $scopes
            . '">'
        );
    }

    /**
     * One stylesheet per scope however many files it registered: a generated entry importing them in order.
     *
     * @param list<string> $paths
     */
    private static function entry(string $root, array $paths): string
    {
        $file = self::entryDirectory() . '/' . sha1($root) . '.scss';
        $body = implode('', array_map(static fn(string $path): string => '@import "' . $path . "\";\n", $paths));

        if (@file_get_contents($file) !== $body) {
            @mkdir(dirname($file), 0o775, true);
            file_put_contents($file, $body, LOCK_EX);
        }

        return $file;
    }

    private static function entryDirectory(): string
    {
        return \BASE_PATH . 'storage/app/scoped-styles';
    }

    private static function directory(string $root): string
    {
        return rtrim(str_replace('\\', '/', $root), '/') . '/';
    }

    private static function file(string $path): string
    {
        return str_replace('\\', '/', realpath($path) ?: $path);
    }
}
