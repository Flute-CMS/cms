<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\BlockPresetSource;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\GuestLinks;
use Flute\Core\Modules\Sections\Support\MotionSpec;
use Flute\Core\Modules\Sections\Support\VisibilityActor;
use Flute\Core\Modules\Sections\Support\VisibilityGate;

/**
 * Flat foreach over the snapshot. schemaVersion migration is IN-MEMORY only:
 * public GET never writes DB; physical snapshot updates happen on next edit/publish.
 */
final class SectionRenderer
{
    /** bump = bulk logical invalidation of all section data caches */
    public const DATA_CACHE_VERSION = 1;

    public const STYLES_ATTRIBUTE = 'sections.styles.emitted';

    public const OVERRIDE_STYLES_ATTRIBUTE = 'sections.override.styles';

    /**
     * Blocks carry their own stylesheets. Attaching them here — not in the
     * document view — is what makes a module zone on an ordinary theme page
     * look the same as a Studio document; without it the markup renders raw.
     */
    private const STYLESHEETS = [
        // axes.css first: it defines the tokens and axes every block file reads.
        'Core/Modules/Sections/Resources/assets/axes.css',
        'Core/Modules/Sections/Resources/assets/sections.css',
        'Core/Modules/Sections/Resources/assets/cards.css',
        'Core/Modules/Sections/Resources/assets/showcase.css',
        'Core/Modules/Sections/Resources/assets/slider.css',
        'Core/Modules/Sections/Resources/assets/scenes.css',
        'Core/Modules/Sections/Resources/assets/layout.css',
        'Core/Modules/Sections/Resources/assets/primitives.css',
        'Core/Modules/Sections/Resources/assets/layout.js',
    ];

    public function __construct(
        private readonly SectionRegistry $registry,
    ) {
    }

    /**
     * Data-cache key: type.schemaVersion.hash(settings).siteContext.locale.version; a source may
     * answer in the visitor's language. An old key after a settings change lives out its TTL.
     *
     * @param class-string<Section> $sectionClass
     */
    public static function dataCacheKey(
        string $sectionClass,
        array $settings,
        string $siteContext,
        string $locale,
    ): string {
        return sprintf(
            'sections.data.%s.%d.%s.%s.%s.%d',
            $sectionClass::key(),
            $sectionClass::schemaVersion(),
            md5((string) json_encode($settings)),
            $siteContext,
            $locale,
            self::DATA_CACHE_VERSION,
        );
    }

    public static function rootAttributes(string $sectionClass, array $entry, array $presetValues = []): string
    {
        $out = '';
        foreach (RecipeResolver::values($entry, $sectionClass::axes(), $presetValues) as $axis => $value) {
            $out .= ' ' . AxisSchema::attribute($axis) . '="' . $value . '"';
        }

        return $out;
    }

    public static function presetValues(array $entry): array
    {
        if (!is_array($entry['preset'] ?? null) || !app()->has(BlockPresetSource::class)) {
            return [];
        }

        $source = app(BlockPresetSource::class);

        return $source instanceof BlockPresetSource ? $source->presetValues($entry) : [];
    }

    public static function visible(array $entry, SectionContext $ctx, ?VisibilityActor $actor = null): bool
    {
        $rules = $entry['visibility'] ?? null;
        if ($ctx->isPreview() || !is_array($rules) || $rules === []) {
            return true;
        }

        return !VisibilityGate::gated($rules, $actor ?? VisibilityActor::current());
    }

    public function render(array $document, SectionContext $ctx): string
    {
        $document = DocumentTranslations::localize($document, DocumentTranslations::localeFor($ctx), $this->registry);
        $sections = is_array($document['sections'] ?? null) ? $document['sections'] : [];
        $html = $this->renderList($sections, $ctx, 1);

        if ($html === '') {
            return '';
        }

        // a frame-only render must neither load the section stylesheets nor spend the once-per-request flag
        return ( ShellPlacement::onlyShell($sections, $this->registry) ? '' : self::styles() ) . $html;
    }

    private function renderList(array $nodes, SectionContext $ctx, int $depth): string
    {
        $html = '';
        foreach ($this->renderNodes($nodes, $ctx, $depth) as $child) {
            $html .= $child['html'];
        }

        return $html;
    }

    /**
     * Rendered children as a list: a plain container concatenates
     * `html`, while tabs and accordion also need each child's own label — which
     * a single concatenated string cannot carry.
     *
     * Depth is re-checked here: a document may reach the DB around the normalizer.
     *
     * @return list<array{id: string, type: string, settings: array, html: string}>
     */
    private function renderNodes(array $nodes, SectionContext $ctx, int $depth): array
    {
        if ($depth > DocumentNormalizer::MAX_DEPTH) {
            return [];
        }

        $out = [];
        foreach ($nodes as $entry) {
            if (!is_array($entry) || !empty($entry['hidden']) || !self::visible($entry, $ctx)) {
                continue;
            }
            $sectionClass = $this->registry->get((string) ( $entry['type'] ?? '' ));
            if ($sectionClass === null) {
                continue; // module removed: skip silently on public
            }

            $html = $this->renderOne($sectionClass, $entry, $ctx, $depth);
            if ($html === '') {
                continue;
            }

            $out[] = [
                'id' => (string) ( $entry['id'] ?? '' ),
                'type' => (string) ( $entry['type'] ?? '' ),
                'settings' => is_array($entry['settings'] ?? null) ? $entry['settings'] : [],
                'html' => $html,
            ];
        }

        return $out;
    }

    /** Stylesheet tags, once per request no matter how many zones/documents render. */
    public static function styles(): string
    {
        if (!function_exists('request') || !function_exists('app')) {
            return '';
        }

        $request = request();

        if ($request->attributes->get(self::STYLES_ATTRIBUTE) === true) {
            return '';
        }

        $request->attributes->set(self::STYLES_ATTRIBUTE, true);

        $assets = app(\Flute\Core\Template\TemplateAssets::class);
        $out = '';

        foreach (self::STYLESHEETS as $stylesheet) {
            $out .= $assets->assetFunction($stylesheet, false);
        }

        return $out;
    }

    /** @param class-string<Section> $sectionClass */
    private function renderOne(string $sectionClass, array $entry, SectionContext $ctx, int $depth = 1): string
    {
        $policy = $sectionClass::meta()->dataPolicy;

        try {
            $settings = is_array($entry['settings'] ?? null) ? $entry['settings'] : [];
            $from = (int) ( $entry['schemaVersion'] ?? 1 );
            if ($from < $sectionClass::schemaVersion()) {
                $settings = $sectionClass::migrateSettings($settings, $from); // in-memory only
            }

            $variant = (string) ( $entry['variant'] ?? 'default' );
            if (preg_match('/^[a-z0-9-]+$/', $variant) !== 1) {
                $variant = 'default';
            }

            if (!$sectionClass::shown($settings, $variant)) {
                return '';
            }

            // children arrive rendered: a container view places them, it never
            // learns how a node is stored.
            $children = $sectionClass::accepts() === []
                ? []
                : $this->renderNodes(TreePath::childrenOf($entry), $ctx, $depth + 1);

            $data = $this->resolveData($sectionClass, $settings, $ctx, $policy);
            if (!$ctx->isPreview() && VisibilityActor::current()->loggedIn) {
                $settings = GuestLinks::strip(
                    $settings,
                    function_exists('request') ? (string) request()->getHost() : '',
                );
            }
            $inner =
                $this->overridden($sectionClass, $variant, $settings, $data, $children)
                ?? (string) view($sectionClass::view(), [
                    'type' => $sectionClass::key(),
                    'settings' => $settings,
                    'data' => $data,
                    'variant' => $variant,
                    'children' => $children,
                ] + self::viewData($sectionClass, $settings, $data, $ctx))->render();

            // A leaf block with nothing to show today leaves no empty box holding a gap on the page;
            // the editor keeps the box so the block can still be selected.
            if (!$ctx->isPreview() && $sectionClass::accepts() === [] && trim($inner) === '') {
                return '';
            }

            $key = $sectionClass::key();
            $slug = str_replace('.', '-', $key);
            $rawId = (string) ( $entry['id'] ?? '' );
            $id = htmlspecialchars($rawId, ENT_QUOTES);

            if ($sectionClass::meta()->category === SectionMeta::SHELL) {
                $shell = ShellPlacement::wrap($rawId, $key, $inner, $sectionClass::boost(), $variant);

                return $shell === '' ? '' : NodeStyle::css($entry, $id, !$ctx->isPreview()) . $shell;
            }

            $axes = self::rootAttributes($sectionClass, $entry, self::presetValues($entry));
            $classes = NodeStyle::classes($entry);
            $css = NodeStyle::css($entry, $id, !$ctx->isPreview());
            $motion = MotionSpec::normalize($entry['motion'] ?? null);
            $css .= $motion === [] ? '' : MotionSpec::assets();
            $axes .= MotionSpec::attributes($motion) . LiveRefresh::attributes($inner, $children, $ctx, $rawId);

            // A system block draws content its owning controller handed over for
            // THIS request; a standalone re-render (studio wire) has no such
            // payload, so it must be recognisable and keep what is on screen.
            $system = $sectionClass::meta()->system ? ' data-fs-system' : '';

            return (
                $css
                . "<section class=\"fs fs-{$slug} fs-v-{$variant}{$classes}\" id=\"{$id}\" data-fs-id=\"{$id}\""
                . " data-fs-block=\"{$key}\"{$system}{$axes}>{$inner}</section>"
            );
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.render_failed', [
                'type' => $sectionClass::key(),
                'error' => $e->getMessage(),
            ]);
            if (!$policy->failSoft) {
                throw $e;
            }

            return ''; // one section failure must not take down the page
        }
    }

    /**
     * @param class-string<Section> $sectionClass
     * @param list<array{html: string}> $children
     */
    private function overridden(
        string $sectionClass,
        string $variant,
        array $settings,
        array $data,
        array $children,
    ): ?string {
        $overrides = BlockOverrideLocator::locate();

        if ($overrides === null) {
            return null;
        }

        $type = $sectionClass::key();

        try {
            if (!$overrides->covers($type, $variant)) {
                return null; // no override: the Blade view renders, the model is never built
            }

            $html = $overrides->render(
                $type,
                $variant,
                $sectionClass::templateModel($settings, $data, $variant),
                $sectionClass::parts($settings, $data, $children),
                $sectionClass::contract(),
            );

            return $html === null ? null : $this->overrideStyles($overrides, $type) . $html;
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.override_failed', ['type' => $type, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function overrideStyles(BlockOverrides $overrides, string $type): string
    {
        $request = function_exists('request') ? request() : null;
        $done = $request?->attributes->get(self::OVERRIDE_STYLES_ATTRIBUTE, []) ?? [];

        if (isset($done[$type])) {
            return '';
        }

        $styles = $overrides->styles($type);
        $done[$type] = true;
        $request?->attributes->set(self::OVERRIDE_STYLES_ATTRIBUTE, $done);

        return $styles;
    }

    /**
     * What `data()` returned, as variables of the view too (`$rows`, not only `$data['rows']`). With nothing
     * to show — a preview of a block without its source, a source that failed soft — the block's declared
     * sample stands in, so a palette card or an empty page never meets an undefined variable.
     *
     * @param class-string<Section> $sectionClass
     * @return array<string, mixed>
     */
    private static function viewData(string $sectionClass, array $settings, array $data, SectionContext $ctx): array
    {
        if ($data === [] && $ctx->isPreview()) {
            $data = $sectionClass::placeholderData($settings);
        }

        return array_filter(
            $data,
            static fn($key): bool => is_string($key) && preg_match('/^[a-z_][a-z0-9_]*$/i', $key) === 1,
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** @param class-string<Section> $sectionClass */
    private function resolveData(string $sectionClass, array $settings, SectionContext $ctx, DataPolicy $policy): array
    {
        if ($ctx->isPreview() && $policy->editorMode !== DataPolicy::EDITOR_REAL) {
            // placeholder — section sample data; do not hit live source in editor;
            // disabled — static with no data
            return (
                $policy->editorMode === DataPolicy::EDITOR_PLACEHOLDER ? $sectionClass::placeholderData($settings) : []
            );
        }

        /** @var Section $section */
        $section = new $sectionClass();

        if ($policy->ttl <= 0) {
            return $section->data($settings, $ctx);
        }

        /** @var \Flute\Core\Cache\AbstractCacheDriver $cache */
        $cache = cache();
        $key = self::dataCacheKey($sectionClass, $settings, $ctx->siteContext, LocaleText::currentLocale());

        $cached = $cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        // source error cached for errorTtl — do not hammer a failing provider
        $errorKey = $key . '.error';
        if ($cache->get($errorKey) !== null) {
            return [];
        }

        try {
            $data = $section->data($settings, $ctx);
        } catch (\Throwable $e) {
            $cache->set($errorKey, 1, max(1, $policy->errorTtl));
            if ($policy->failSoft) {
                logs('sections')->warning('sections.data_failed', [
                    'type' => $sectionClass::key(),
                    'error' => $e->getMessage(),
                ]);

                return []; // fail-soft: safe empty state, page stays up
            }

            throw $e;
        }

        if ($data !== [] || $policy->cacheEmpty) { // empty aggregates are not cached unless cacheEmpty
            $cache->set($key, $data, $policy->ttl);
        }

        return $data;
    }
}
