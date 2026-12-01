<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

use Flute\Core\Template\TemplateCompiler;
use Flute\Core\Template\TemplateScssCompiler;
use Flute\Core\Template\ThemeFallbackResolver;
use Flute\Core\Theme\ThemePreview;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use GuzzleHttp\Client;
use Illuminate\View\Compilers\BladeCompiler;
use ScssPhp\ScssPhp\Exception\SassException;

/**
 * Whether a theme can go in front of people: the checks, then the real site rendered with it. Nothing is activated here.
 * The renders go through the server's own HTTP as a signed request only this install can make, never cached or shown to visitors.
 *
 * @mago-ignore analysis:invalid-method-access,non-existent-class-like,mixed-assignment,mixed-argument,mixed-method-access,impossible-assignment,no-valid-catch-type-found,non-existent-catch-type,non-existent-class,non-existent-method,possibly-invalid-argument,avoid-catching-error
 *
 * @mago-ignore analysis:mixed-assignment,mixed-argument,mixed-method-access,impossible-assignment,no-valid-catch-type-found,non-existent-catch-type,non-existent-class,non-existent-method,possibly-invalid-argument,avoid-catching-error
 */
final class ThemeCheck
{
    /** path => the statuses a healthy theme answers with */
    public const PAGES = ['/' => [200], '/privacy' => [200], '/flute-theme-check-404' => [404]];

    /** theme.json `check_paths`: more pages of this site the theme must render (a login wall or redirect is fine). */
    public const PATHS_KEY = 'check_paths';

    public const PATHS_MAX = 12;

    private const PATH_STATUSES = [200, 302, 401, 403];

    public function __construct(
        private readonly ?Client $client = null,
    ) {
    }

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public function run(string $key, bool $render = true): array
    {
        $root = path('app/Themes/' . $key);
        $errors = $this->manifest($key, $root);

        if ($errors === []) {
            $errors = ThemeLint::check($root);
        }

        $lines = [];

        if ($errors === []) {
            $lines[] = 'Manifest and safety lint: ok.';
            $errors = array_merge($this->scss($root), $this->views($key, $root));
        }

        if ($errors === []) {
            $lines[] = 'SCSS and Blade compile: ok.';

            if ($render) {
                [$rendered, $errors] = $this->render($key);
                $lines = array_merge($lines, $rendered);
            }
        }

        foreach ($errors as $error) {
            $lines[] = 'ERROR ' . $error;
        }

        return ['ok' => $errors === [], 'lines' => $lines];
    }

    /** @return list<string> */
    private function manifest(string $key, string $root): array
    {
        if (preg_match(ThemePreview::KEY_PATTERN, $key) !== 1 || !is_dir($root)) {
            return ["no theme '{$key}' in app/Themes"];
        }

        $manifest = json_decode((string) @file_get_contents($root . '/theme.json'), true);

        if (!is_array($manifest)) {
            return ['theme.json is missing or is not valid JSON: ' . json_last_error_msg()];
        }

        $parent = $manifest['extends'] ?? $manifest['parent'] ?? null;

        return match (true) {
            !is_string($manifest['name'] ?? null) || trim((string) $manifest['name']) === '' => [
                'theme.json: "name" is required',
            ],
            $parent !== null && ( !is_string($parent) || !is_file(path("app/Themes/{$parent}/theme.json")) ) => [
                'theme.json: "extends" names no installed theme',
            ],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function scss(string $root): array
    {
        $entry = $root . '/assets/sass/app.scss';

        if (!is_file($entry)) {
            return [];
        }

        // The entry replaces the parent's: without this import the page keeps none of the parent's styles.
        $manifest = json_decode((string) @file_get_contents($root . '/theme.json'), true);
        $parent = is_array($manifest) ? $manifest['extends'] ?? $manifest['parent'] ?? null : null;
        $bundle = is_string($parent) ? "Themes/{$parent}/assets/sass/app" : null;

        if (
            $bundle !== null
            && preg_match(
                '#@import\s+["\']' . preg_quote($bundle, '#') . '(\.scss)?["\']#',
                (string) file_get_contents($entry),
            ) !== 1
        ) {
            return [
                "assets/sass/app.scss must keep @import '{$bundle}'; as its first import — the site loads ONLY this "
                    . 'entry, so without it every standard style is gone (unstyled header, huge images). Put it back.',
            ];
        }

        $source = '';

        foreach (template()->getTemplateAssets()->sharedScssPartials() as $partial) {
            $source .= (string) @file_get_contents(path($partial)) . "\n";
        }

        try {
            ( new TemplateScssCompiler() )->compile($source . '@import "' . $entry . '";', [
                dirname($entry),
                rtrim(path('app'), '/'),
            ]);
        } catch (SassException $e) {
            $span = $e->getSpan();

            return [sprintf(
                'SCSS: %s `%s` in %s on line %d',
                rtrim($e->getOriginalMessage(), '.'),
                $span->getText(),
                self::relative(rawurldecode($span->getSourceUrl()?->getPath() ?? $entry)),
                $span->getStart()->getLine() + 1,
            )];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function views(string $key, string $root): array
    {
        $views = $root . '/views';

        if (!is_dir($views)) {
            return [];
        }

        $compiler = self::compiler($key);
        // Static on Blade's compiler: a view that stops halfway would leave its component open for the next compile.
        $stack = new \ReflectionProperty(BladeCompiler::class, 'componentHashStack');
        $open = $stack->getValue();
        $errors = [];

        foreach (template()->getBladeFiles($views) as $file) {
            $relative = substr($file, strlen($root) + 1);

            $php = '';

            try {
                token_get_all($php = $compiler->compileString((string) file_get_contents($file)), TOKEN_PARSE);
            } catch (\Throwable $e) {
                $errors[] = "{$relative}: " . self::relative(ThemeLintCompiler::problem($e, $php));
            } finally {
                $stack->setValue(null, $open);
            }
        }

        return $errors;
    }

    /**
     * A copy of the engine's compiler with the components a public page of `$key` would compile with: this request's
     * public table without the active theme's (the admin's never in it), the kit where no theme
     * claims an alias, the theme's hierarchy over both. The engine's own table is left as it is.
     */
    private static function compiler(string $key): BladeCompiler
    {
        $compiler = clone template()->getBlade()->compiler();
        $themes = self::components($key);

        if (!$compiler instanceof TemplateCompiler) {
            foreach ($themes as $alias => $view) {
                $compiler->component($view, $alias);
            }

            return $compiler;
        }

        $table = $compiler->publicTable();
        $site = array_filter($table[0], static fn(string $view): bool => !str_starts_with($view, 'Themes.'));
        $table[0] = $themes + $site + UIKitServiceProvider::coreComponents();
        $compiler->setTable($table);

        return $compiler;
    }

    /**
     * `<x-*>` aliases of the theme's hierarchy, child first.
     *
     * @return array<string, string> alias => view
     */
    private static function components(string $key): array
    {
        $components = [];

        foreach (ThemeFallbackResolver::getThemeHierarchy($key, ThemeScaffold::PARENT, path('app') . '/') as $theme) {
            $dir = path("app/Themes/{$theme}/views/components");

            if (!is_dir($dir)) {
                continue;
            }

            foreach (template()->getBladeFiles($dir) as $file) {
                $alias = str_replace('/', '.', substr($file, strlen($dir) + 1, -strlen('.blade.php')));
                $components[$alias] ??= "Themes.{$theme}.views.components.{$alias}";
            }
        }

        return $components;
    }

    /**
     * @return array{0: list<string>, 1: list<string>} report lines, errors
     */
    private function render(string $key): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $client = $this->client ?? new Client();
        $lines = [];
        $errors = [];

        foreach (self::PAGES + array_fill_keys(self::paths($key), self::PATH_STATUSES) as $path => $expected) {
            try {
                $response = $client->request('GET', $base . $path, [
                    'timeout' => 20,
                    'connect_timeout' => 5,
                    'http_errors' => false,
                    'allow_redirects' => false,
                    'headers' => [
                        ThemePreview::CHECK_HEADER => ThemePreview::checkToken($key),
                        'User-Agent' => 'Flute-Theme-Check/1.0',
                    ],
                ]);
            } catch (\Throwable $e) {
                $errors[] = "GET {$path}: the site did not answer (" . mb_substr($e->getMessage(), 0, 200) . ')';

                continue;
            }

            $status = $response->getStatusCode();
            $theme = $response->getHeaderLine(ThemePreview::THEME_HEADER);
            $why = $response->getHeaderLine(ThemePreview::ERROR_HEADER);

            if ($why !== '' || !in_array($status, $expected, true)) {
                $errors[] = "GET {$path} rendered {$status}" . ( $why !== '' ? ": {$why}" : '' );
            } elseif ($theme !== $key && ( $status < 300 || $status >= 400 )) {
                $errors[] = "GET {$path} was not rendered with '{$key}' (the server ignored the check: resident worker, or theme cache not refreshed)";
            } else {
                $lines[] = "GET {$path}: {$status}" . ( $theme === $key ? ", rendered with {$key}." : '.' );
            }
        }

        return [$lines, $errors];
    }

    /** @return list<string> the theme's own `check_paths`: local paths only, anything else dropped */
    public static function paths(string $key): array
    {
        $manifest = json_decode((string) @file_get_contents(path("app/Themes/{$key}/theme.json")), true);
        $declared = is_array($manifest) && is_array($manifest[self::PATHS_KEY] ?? null)
            ? $manifest[self::PATHS_KEY]
            : [];
        $paths = [];

        foreach ($declared as $path) {
            if (
                is_string($path)
                && preg_match('#^/(?!/)[A-Za-z0-9_\-./~%]{0,200}$#', $path) === 1
                && !str_contains($path, '..')
                && !isset(self::PAGES[$path])
            ) {
                $paths[$path] = true;
            }
        }

        return array_slice(array_keys($paths), 0, self::PATHS_MAX);
    }

    private static function relative(string $text): string
    {
        return mb_substr(str_replace(path() . '/', '', $text), 0, 600);
    }
}
