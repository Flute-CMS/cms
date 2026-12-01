<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Content\SiteInventory;
use Flute\Core\Modules\Studio\Fonts\FontCatalog;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Presets\Preset;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Site\PendingChanges;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\SiteKit\SiteKitWiring;
use Flute\Core\Modules\Studio\Skin\SkinBackground;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinSchema;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Flute\Core\Modules\Studio\Wire\StudioPagesSurface;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Core\Template\TemplateAssets;
use Flute\Core\Theme\ThemePreview;

/**
 * Everything the editor shell (`?studio=1`) reads once at start, as one JSON payload.
 *
 * @mago-ignore analysis:mixed-method-access,mixed-assignment,mixed-argument — container services and catalog rows are untyped
 */
final class StudioBoot
{
    /** Enum tokens of the Style tab by section, keyed by the control the editor writes. */
    public const SEGMENTS = [
        'shape' => [
            'shape' => 'shape',
            'elevation' => 'elevation',
            'radius' => 'radius.scale',
            'density' => 'density',
        ],
        'type' => ['type.scale' => 'type.scale'],
        'motion' => ['motion' => 'motion', 'motion.speed' => 'motion.speed'],
    ];

    public const COLORS = [
        'base' => ['background', 'foreground', 'surface', 'surface.secondary', 'muted', 'border', 'separator'],
        'accent' => ['accent', 'accent.foreground'],
        'status' => ['success', 'success.foreground', 'warning', 'warning.foreground', 'danger', 'danger.foreground'],
    ];

    private const CODEMIRROR = 'Core/Modules/Admin/UI/Resources/assets/third-party/codemirror.min.js';

    /** The assistant bound in the container, or null when there is none. */
    public static function assistant(): ?StudioAssistant
    {
        return app()->has(StudioAssistant::class) ? app(StudioAssistant::class) : null;
    }

    /** @return array<string, mixed> */
    public static function data(array $skinState): array
    {
        $target = EditTarget::current();
        $shadowed = $target !== null && StudioPagesSurface::shadowed(trim(request()->getPathInfo(), '/'))
            ? ['id' => $target->id(), 'name' => $target->name()]
            : null;
        // The site serves the route there, so the editor shows what the canvas shows: the section, not the page.
        $target = $shadowed === null ? $target : null;
        $types = app(BlockCatalog::class)->types();
        $categories = [];

        foreach (BlockCatalog::GROUPS as $key) {
            $categories[$key] = __('studio-editor.palette.categories.' . $key);
        }

        return [
            'v' => 2,
            // Path only, like the canvas: an absolute URL on another host alias would break every request.
            'wire' => (string) ( parse_url((string) url('wire'), PHP_URL_PATH) ?: '/wire' ),
            'csrf' => csrf_token(),
            'urls' => [
                'base' => (string) url('/'),
                'page' => StudioInjector::pageUrl(),
                'modules' => (string) url('admin/modules'),
                'canvas' => StudioInjector::canvasUrl(),
                'palette' => StudioInjector::paletteUrl(),
                'preview' => StudioInjector::previewUrl(),
                'codemirror' => app(TemplateAssets::class)->assetFunction(self::CODEMIRROR, true),
                'download_upload' => (string) route('sections.download.upload'),
            ],
            'page' => $target === null
                ? null
                : [
                    'id' => $target->id(),
                    'name' => $target->name(),
                    'revision' => $target->revision(),
                    'path' => request()->getPathInfo() ?: '/',
                ],
            'foreign' => $target === null ? StudioForeignPage::describe() + ['shadowed' => $shadowed] : null,
            'zones' => self::zones(),
            'can' => [
                'edit' => user()->can(EditTarget::PERMISSION),
                'css' => user()->can(ContentEditor::CSS_PERMISSION),
                'theme' => user()->can(EditTarget::THEME),
                'publish' => user()->can(StudioSiteSurface::PUBLISH),
                'activate' => user()->can(\Flute\Core\Modules\Studio\Themes\ThemeSwitch::ACTIVATE_RIGHT),
            ],
            'markup' => self::assistant()?->markup(),
            'types' => $types,
            'palette' => StudioTools::palette($types),
            'categories' => $categories,
            'limits' => BlockCatalog::limits(),
            'axes' => self::axisLabels(),
            'theme' => self::theme($skinState),
            // The shell itself renders on the active theme; the canvas may show another (`?studio_theme`).
            'frame' => self::frame(app(FrameEditor::class)->state(app(FrameSchema::class)->edited((string) request()->query->get(
                ThemePreview::PARAM,
                '',
            )))) + ['icons' => app(FrameSchema::class)->icons()],
            'skeleton' => self::skeleton(app(FrameSchema::class)->skeleton() !== null),
            'scripts' => self::scripts(user()->can(SiteScript::PERMISSION)),
            'revisions' => array_map(static fn(array $row): int => $row['revision'], app(SiteLayers::class)->all()),
            'pending' => self::pending(),
            'pages' => StudioPagesSurface::rows(
                app(SiteInventory::class)->documents(),
                $target?->id() ?? 0,
                StudioPagesSurface::shadowed(...),
            ),
            'starters' => self::starters(),
            'devices' => StudioChrome::DEVICES,
            'lang' => SiteKitWiring::switcher(),
            'ai' => self::assistant()?->boot(),
            'text' => self::text(),
        ];
    }

    /**
     * The «Site template» node exists only for a theme that declares a skeleton contract.
     *
     * @return array{available: bool}
     */
    public static function skeleton(bool $declared): array
    {
        return ['available' => $declared];
    }

    /** The «Site scripts» node is the owner's: nobody else may read the text. @return array{available: bool} */
    public static function scripts(bool $owner): array
    {
        return ['available' => $owner];
    }

    /** @return array<string, string> dotted key => translated string */
    public static function text(): array
    {
        $out = [];
        $walk = static function (array $node, string $prefix) use (&$walk, &$out): void {
            foreach ($node as $key => $value) {
                $path = $prefix . $key;
                is_array($value) ? $walk($value, $path . '.') : ( $out[$path] = __('studio-editor.' . $path) );
            }
        };
        $walk(require __DIR__ . '/../Resources/lang/en/studio-editor.php', '');

        return $out;
    }

    private static function zones(): array
    {
        $registry = app(ZoneRegistry::class);
        $out = [];

        foreach (ZoneRenderer::rendered() as $key) {
            $zone = $registry->get($key);

            if ($zone !== null) {
                $out[] = ['key' => (string) $key, 'label' => __($zone['label']), 'owner' => (string) $zone['owner']];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function theme(array $state): array
    {
        $presets = [];

        foreach (app(PresetRegistry::class)->all() as $key => $preset) {
            $presets[(string) $key] = [
                'label' => __($preset->label),
                'description' => is_string($preset->meta['description'] ?? null)
                    ? __($preset->meta['description'])
                    : '',
                'font' => is_string($preset->value('font.display')) ? $preset->value('font.display') : '',
                'body' => is_string($preset->value('font.body')) ? $preset->value('font.body') : '',
                'group' => is_string($preset->meta['group'] ?? null) ? $preset->meta['group'] : '',
                'radius' => is_string($preset->value('radius.scale')) ? $preset->value('radius.scale') : '',
                'swatches' => self::swatches($preset),
            ];
        }

        // The theme every site starts from leads the row.
        uksort(
            $presets,
            static fn(string $a, string $b): int => (
                ( $b === PresetRegistry::FALLBACK ) <=> ( $a === PresetRegistry::FALLBACK )
            ),
        );

        $groups = [];

        foreach ($presets as $preset) {
            if ($preset['group'] !== '') {
                $groups[$preset['group']] ??= __('studio.preset_groups.' . $preset['group']);
            }
        }

        return (
            app(SkinEditor::class)->payload()
            + [
                'presets' => $presets,
                'groups' => $groups,
                'segments' => self::segments($state),
                'colors' => self::colors($state),
                'background' => self::enum('background.type')
                + ['fits' => array_combine(SkinBackground::FITS, array_map(
                    static fn(string $fit): string => __('studio.theme.options.' . $fit),
                    SkinBackground::FITS,
                ))],
                'fontGroups' => app(FontCatalog::class)->groups(),
            ]
        );
    }

    /**
     * Light-scheme background, surface, foreground, accent of a preset, for its card in the Style tab;
     * '' where the preset has no hex value.
     *
     * @return list<string>
     */
    public static function swatches(Preset $preset): array
    {
        $out = [];

        foreach (['background', 'surface', 'foreground', 'accent'] as $token) {
            $value = $preset->value($token);
            $hex = is_array($value) ? $value['light'] ?? '' : (string) ( $value ?? '' );
            $out[] = is_string($hex) && preg_match('/^#[0-9a-f]{6}$/i', $hex) === 1 ? strtolower($hex) : '';
        }

        return $out;
    }

    private static function segments(array $state): array
    {
        $segments = [];

        foreach (self::SEGMENTS as $group => $controls) {
            foreach (array_diff_key($controls, array_flip($state['locked'])) as $control => $token) {
                $segments[(string) $control] = self::enum($token) + ['group' => $group];
            }
        }

        return $segments;
    }

    /** @return array<string, array<string, string>> group => token => label, locked tokens left out */
    private static function colors(array $state): array
    {
        $colors = [];

        foreach (self::COLORS as $group => $tokens) {
            foreach (array_diff($tokens, $state['locked']) as $token) {
                $colors[$group][$token] = self::tokenLabel($token);
            }
        }

        return $colors;
    }

    /** @return array{label: string, token: string, options: list<string>, labels: array<string, string>} */
    private static function enum(string $token): array
    {
        $options = SkinSchema::options($token);
        $labels = [];

        foreach ($options as $option) {
            $labels[(string) $option] = __('studio.theme.options.' . $option);
        }

        return ['label' => self::tokenLabel($token), 'token' => $token, 'options' => $options, 'labels' => $labels];
    }

    private static function tokenLabel(string $token): string
    {
        return __('studio.theme.tokens.' . str_replace('.', '_', $token));
    }

    /**
     * Theme labels arrive as `{locale: text}` maps; the editor gets plain text. A colour-token
     * option reads as its theme token's name.
     *
     * @param array{schema: array<string, array<string, mixed>>} $state
     */
    /** Frame state with the schema's labels in the editor's language. */
    public static function frame(array $state): array
    {
        $locale = (string) app()->getLang();

        foreach ($state['schema'] as $key => $field) {
            $labels = [];

            foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $option) {
                $fallback = $field['type'] === FrameSchema::COLOR_TOKEN
                    ? self::tokenLabel((string) $option)
                    : (string) $option;
                $labels[(string) $option] = FrameSchema::text(
                    $field['labels'][(string) $option] ?? null,
                    $fallback,
                    $locale,
                );
            }

            $state['schema'][$key]['label'] = FrameSchema::text($field['label'] ?? null, (string) $key, $locale);
            $state['schema'][$key]['labels'] = $labels;
        }

        return $state;
    }

    private static function axisLabels(): array
    {
        $labels = [];

        foreach (AxisSchema::keys() as $axis) {
            $options = [];

            foreach (AxisSchema::options($axis) as $option) {
                $options[$option] = __('studio.block.values.' . $option);
            }

            $labels[$axis] = ['label' => __('studio.block.axes.' . $axis), 'options' => $options];
        }

        return $labels;
    }

    /** Same count and label as StudioSiteSurface's state event. */
    private static function pending(): array
    {
        $total = PendingChanges::total(StudioSiteSurface::publishable(
            app(SitePublisher::class)->pending(),
            static fn(string $right): bool => user()->can($right),
        ));
        $label = $total === 0 ? __('studio.site.status.clean') : trans_choice('studio.site.status.pending', $total);

        return ['count' => $total, 'label' => $label];
    }

    /** @return list<array{key: string, label: string, hint: string}> */
    private static function starters(): array
    {
        $out = [];

        foreach (app(StarterCatalog::class)->all() as $key => $starter) {
            $label = StarterCatalog::pick($starter['label'] ?? $key, StarterSite::baseLocale());
            // The hint describes the starter to the editor: their language, else English (pick's fallback).
            $hint = StarterCatalog::pick($starter['hint'] ?? '', translation()->getLocale());
            $out[] = ['key' => (string) $key, 'label' => $label, 'hint' => $hint];
        }

        return $out;
    }
}
