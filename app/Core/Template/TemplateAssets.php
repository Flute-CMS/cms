<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Cache\DiskStamp;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Template\Concerns\AssetBundling;
use Flute\Core\Template\Concerns\AssetCaching;
use Flute\Core\Template\Concerns\AssetResolution;
use Flute\Core\Template\Concerns\CssJsImageAssets;
use Flute\Core\Template\Concerns\DevLiveReload;
use Flute\Core\Template\Concerns\RemoteAssets;
use Flute\Core\Template\Concerns\ScssCompilation;

class TemplateAssets
{
    use AssetBundling;
    use AssetCaching;
    use AssetResolution;
    use CssJsImageAssets;
    use DevLiveReload;
    use RemoteAssets;
    use ScssCompilation;

    private const CSS_CACHE_DIR = 'assets/css/cache/';

    private const JS_CACHE_DIR = 'assets/js/cache/';

    private const IMG_CACHE_DIR = 'assets/img/cache/';

    private const SUPPORTED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

    /**
     * Parts of one split stylesheet and what the pipeline may fold into each. `appends`: module SCSS for the
     * context, taken only by the collecting part, else every part ships a copy. `utilities`: _helpers.scss, only
     * for parts that `@extend` its classes.
     * Entries not listed here behave like a normal standalone bundle (both true).
     * Matched as a path suffix, so the keys are deliberately long enough not to collide
     * with a module's own `Resources/assets/scss/admin.scss`.
     */
    private const SCSS_SPLIT_PARTS = [
        // components/* @extend .blur-bg, .flex-center, …
        'Core/Modules/Admin/Resources/assets/sass/admin.scss' => ['appends' => false, 'utilities' => true],
        'Core/Modules/Admin/Resources/assets/sass/admin-ui.scss' => ['appends' => false, 'utilities' => false],
        'Core/Modules/Admin/Resources/assets/sass/admin-shell.scss' => ['appends' => false, 'utilities' => false],
        // Module stylesheets extend both the utilities and the components.
        'Core/Modules/Admin/Resources/assets/sass/admin-modules.scss' => ['appends' => true, 'utilities' => true],
    ];

    /**
     * Shared partials that EMIT css (utility classes) instead of only declaring mixins
     * and functions. Parts that don't extend them can skip the output.
     */
    private const SCSS_UTILITY_PARTIALS = [
        'Core/Template/Resources/sass/_helpers.scss',
    ];

    private const EXTENSION_TO_TYPE = [
        'css' => 'css',
        'scss' => 'css',
        'js' => 'js',
        'mjs' => 'js',
        'jpg' => 'img',
        'jpeg' => 'img',
        'png' => 'img',
        'gif' => 'img',
        'webp' => 'img',
        'svg' => 'img',
    ];

    protected TemplateScssCompiler $scssCompiler;

    protected Template $template;

    protected string $context = 'main';

    private RequestMark $mark;

    protected bool $minifyAssets;

    protected bool $autoprefixAssets;

    protected bool $bundleAssets;

    protected bool $debugMode;

    protected string $appUrl;

    /** Absolute public/ directory, with a trailing slash. */
    protected string $publicRoot;

    protected int $remoteAssetTimeout = 5;

    protected int $remoteAssetMaxBytes = 5242880;

    /**
     * Upper bound on the summed SOURCE byte size of the files folded into a single bundle. A run of ~30 theme
     * JS files collapses into a couple of bundles rather than one oversized blob.
     */
    protected int $bundleChunkMaxBytes = 350000;

    protected array $additionalScssFiles = [
        'main' => [],
        'admin' => [],
    ];

    protected array $additionalPartials = [
        'app/Core/Template/Resources/sass/_mixins.scss',
        'app/Core/Template/Resources/sass/_helpers.scss',
    ];

    /**
     * Import paths by context. One compiler serves both, and under a resident worker both in one process.
     *
     * @var array<string, list<string>>
     */
    protected array $importPaths = [
        'main' => [],
        'admin' => [],
    ];

    protected array $assetPathCache = [];

    protected array $compilationCache = [];

    protected array $fallbackAssetPaths = [];

    protected string $standardTheme = 'standard';

    protected ?array $cachedThemeFallbackOrder = null;

    protected static float $assetsCompileTime = 0.0;

    /**
     * Last SCSS compile error (set by compileScss) for the dev live-reload overlay; kept across the pass so a sibling bundle does not hide it.
     */
    protected ?string $lastScssError = null;

    public function getLastScssError(): ?string
    {
        return $this->lastScssError;
    }

    public function __construct(?string $publicRoot = null)
    {
        $this->publicRoot = rtrim($publicRoot ?? \BASE_PATH . 'public', '/\\') . '/';
        $this->minifyAssets = config('assets.minify');
        $this->autoprefixAssets = (bool) config('assets.autoprefix', false);
        $this->bundleAssets = (bool) config('assets.bundle', false);
        $this->debugMode = false;
        $this->appUrl = config('app.url');
        $timeout = (int) ( config('assets.remote_asset_timeout') ?? 5 );
        $this->remoteAssetTimeout = $timeout > 0 ? $timeout : 5;
        $maxBytes = (int) ( config('assets.remote_asset_max_bytes') ?? 0 );
        if ($maxBytes > 0) {
            $this->remoteAssetMaxBytes = $maxBytes;
        }

        $chunkLimit = (int) ( config('assets.bundle_chunk_max_bytes') ?? 0 );

        if ($chunkLimit > 0) {
            $this->bundleChunkMaxBytes = $chunkLimit;
        }

        if (is_development()) {
            $this->debugMode = true;
        }

        $this->scssCompiler = new TemplateScssCompiler();

        $this->importPaths['main'][] = path('app');
        $this->mark = new RequestMark();
    }

    /**
     * Main or admin, for the request being answered. A worker builds this object once, before any request:
     * what the constructor saw says nothing about the page a later request renders.
     */
    protected function context(): string
    {
        if (defined('FLUTE_WORKER') && FLUTE_WORKER && isset($this->template) && $this->mark->changed()) {
            $this->context = $this->template->assetContext();
        }

        return $this->context;
    }

    public function init(Template $template, string $context = 'main'): void
    {
        $this->template = $template;
        $this->context = $context;

        $this->template->addDirective('at', static function ($expression) {
            if (str_contains($expression, ',')) {
                return "<?php echo app('Flute\\Core\\Template\\TemplateAssets')->assetFunction({$expression}); ?>";
            }

            return "<?php echo app('Flute\\Core\\Template\\TemplateAssets')->assetFunction({$expression}, false); ?>";
        });

        // @bundle([expr, expr, ...], 'js') — render an ORDERED run of asset expressions as one-or-few
        // content-hashed bundles when config('assets.bundle') is on, else per-file (byte-identical to
        // a sequence of bare `@at(...)`). Single wiring point for no-node bundling.
        $this->template->addDirective(
            'bundle',
            static fn($expression) => "<?php echo app('Flute\\Core\\Template\\TemplateAssets')->renderAssetGroup({$expression}); ?>",
        );

        // @store('name', $data) — server-side hydration island for FluteStore.
        $this->template->addDirective(
            'store',
            static fn($expression) => "<?php echo app('Flute\\Core\\Store\\StoreDirective')->hydrate({$expression}); ?>",
        );

        $this->loadThemeScssAppends();
        $this->loadThemeScopedStyles();

        if (is_development()) {
            $this->injectDevLiveReload();
        }
    }

    public function addScssFile(string $path, string $context): void
    {
        if (file_exists($path) && pathinfo($path, PATHINFO_EXTENSION) === 'scss') {
            // A provider registers on every request of a worker: a second copy would change the bundle's
            // name, so each request would compile the stylesheet again, one copy longer.
            if (!in_array($path, $this->additionalScssFiles[$context] ?? [], true)) {
                $this->additionalScssFiles[$context][] = $path;
            }
        } else {
            logs()->warning("SCSS file not found or invalid: {$path}");
        }
    }

    /** The `<link>` tags of one SCSS file compiled on its own (no appends); see ScopedStyles. */
    public function compileSheet(string $scssPath): string
    {
        return $this->processScssAsset($scssPath, $scssPath);
    }

    /**
     * @param list<string> $urls compiled sheets under public/, in cascade order
     * @return ?string URL of one sheet holding them all
     */
    public function bundleSheets(array $urls): ?string
    {
        $base = rtrim((string) url('/'), '/') . '/';

        return $this->bundleFiles(array_map(
            fn(string $url): string => $this->publicRoot . strtok(substr($url, strlen($base)), '?'),
            $urls,
        ));
    }

    /** @param list<string> $files absolute CSS files, in cascade order */
    public function bundleFiles(array $files): ?string
    {
        $relative = DiskStamp::remember(
            'files.' . sha1(serialize([$files, $this->minifyAssets])),
            fn(): array => [( new AssetBundler($this->minifyAssets, $this->publicRoot) )->bundleCss($files), $files],
            fn(?string $built): bool => $built !== null && is_file($this->publicRoot . $built),
        );

        return $relative === null
            ? null
            : url($relative) . '?v=' . ( @filemtime($this->publicRoot . $relative) ?: time() );
    }

    /** @return array<int, string> partials prepended to every bundle (mixins, helpers), site-relative */
    public function sharedScssPartials(): array
    {
        return $this->additionalPartials;
    }

    /**
     * Pre-compile the core SCSS bundles for the given contexts into the live + last-good
     * cache. Used by warmup/optimize so a "warmed" site never serves a cold SCSS artifact.
     *
     * @param array<int, string> $contexts
     * @return array<string, bool> expression => warmed
     */
    public function warmCoreScssBundles(array $contexts = ['main', 'admin'], bool $force = false): array
    {
        $bundles = [
            'main' => [tt('assets/sass/app.scss')],
            // Same four parts (and order) shell-chrome.blade.php renders.
            'admin' => [
                'Core/Modules/Admin/Resources/assets/sass/admin.scss',
                'Core/Modules/Admin/Resources/assets/sass/admin-ui.scss',
                'Core/Modules/Admin/Resources/assets/sass/admin-shell.scss',
                'Core/Modules/Admin/Resources/assets/sass/admin-modules.scss',
            ],
        ];

        $previousContext = $this->context();
        $results = [];

        try {
            foreach ($contexts as $context) {
                if (!isset($bundles[$context])) {
                    continue;
                }

                $this->context = $context;

                foreach ($bundles[$context] as $expression) {
                    $results[$context . ':' . $expression] = $this->warmScssBundle($expression, $force);
                }
            }
        } finally {
            $this->context = $previousContext;
        }

        return $results;
    }

    public function addImportPath(string $path, string $context = 'main'): void
    {
        if (is_dir($path) && !in_array($path, $this->importPaths[$context] ?? [], true)) {
            $this->importPaths[$context][] = $path;
        }
    }
}
