<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Modules\Sections\Renderer\BlockOverrideLocator;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Components\ComponentFields;
use Flute\Core\Modules\Studio\Components\ComponentSection;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

final class ContentState
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_CLEAN = 'clean';

    public const STATUS_PUBLISHED = 'published';

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly SectionRenderer $renderer,
        private readonly PresetRegistry $presets,
        private readonly BlockCatalog $catalog,
    ) {
    }

    /** `$meta`: page settings values, only for reads and the `meta` op — op answers ride in HX-Trigger. */
    public function of(EditSurface $target, ?string $status = null, bool $meta = false): array
    {
        $doc = $target->draft();
        [$draft, $published] = $this->compared($target, $doc);
        $dirty = $target->isPublished() ? $draft !== $published : ( $doc['sections'] ?? [] ) !== [];

        $state = [
            'page' => $target->id(),
            'zone' => $target->zone(),
            'name' => $target->name(),
            'revision' => $target->revision(),
            'dirty' => $dirty,
            'published' => $target->isPublished(),
            'status' => $status ?? ( $dirty ? self::STATUS_DRAFT : self::STATUS_CLEAN ),
            'time' => date('H:i'),
            'blocks' => $this->outline($doc),
            'changes' => $this->changes($draft, $published),
        ];

        if ($meta && $target->zone() === '') {
            $state['meta'] = self::meta($doc);
        }

        return $state;
    }

    public function html(array $doc): string
    {
        return $this->renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
    }

    /**
     * Everything the inspector needs for ONE block; the state carries only the outline, so an op
     * answer stays small enough for the HX-Trigger header.
     */
    public function block(EditSurface $target, string $id): ?array
    {
        $doc = $target->draft();
        $path = TreePath::locate($doc, $id);
        $entry = $path === null ? null : TreePath::at($doc, $path);

        if ($path === null || $entry === null) {
            return null;
        }

        $type = (string) ( $entry['type'] ?? '' );
        $class = $this->registry->get($type);
        $settings = is_array($entry['settings'] ?? null) ? $entry['settings'] : [];
        $described = $this->catalog->describe($type);
        $forked = BlockOverrideLocator::locate()?->variants($type) ?? [];

        $out = [
            'id' => $id,
            'type' => $type,
            'known' => $class !== null,
            'system' => $class !== null && $class::meta()->system,
            'hidden' => !empty($entry['hidden']),
            'variant' => (string) ( $entry['variant'] ?? 'default' ),
            'settings' => $settings,
            'title' => $this->label($entry),
            'classes' => is_string($entry['classes'] ?? null) ? $entry['classes'] : '',
            'css' => is_string($entry['css'] ?? null) ? $entry['css'] : '',
            'visibility' => is_array($entry['visibility'] ?? null) ? $entry['visibility'] : [],
            'motion' => is_array($entry['motion'] ?? null) ? $entry['motion'] : [],
            'fields' => $described['fields'] ?? [],
            'variants' => ( $described['variants'] ?? [] ) + $forked,
            'forked' => array_keys($forked),
        ];

        if ($type === ComponentSection::KEY) {
            // A component shows the settings it declares, under its own name — never the whole typed pool.
            $store = app(ComponentStore::class);
            $key = $settings['component'] ?? '';
            $definition = $store->drafts()[$key] ?? $store->all()[$key] ?? null;
            $out['fields'] = ComponentFields::inspector($out['fields'], $definition['fields'] ?? []);
            $out['title'] = $definition['label'] ?? $out['title'];
        }

        if ($class === null) {
            return $out + ['axes' => [], 'values' => [], 'changed' => [], 'preset' => '', 'accepts' => []];
        }

        $allowed = $class::axes();
        $context = count($path) > 1 ? [AxisSchema::CONTEXT_SLOT => true] : [];
        $values = $this->presets->presetValues($entry);
        $style = RecipeResolver::style($entry, $allowed, $values);

        $out['axes'] = AxisSchema::panel($allowed, $settings, $style, $context);
        $out['values'] = RecipeResolver::values($entry + ['context' => $context], $allowed, $values);
        $out['changed'] = array_keys(RecipeSchema::flatten($entry['overrides'] ?? null));
        $out['preset'] = (string) ( RecipeSchema::preset($entry['preset'] ?? null)['key'] ?? '' );
        $out['accepts'] = $class::accepts();

        return $out;
    }

    /**
     * Tree and flags only: labels live per type in boot `types`; the title comes with `block`.
     * Escaped Cyrillic inflates HX-Trigger: 40 titles alone blow its 8 KB limit.
     */
    private function outline(array $doc): array
    {
        $out = [];
        $parents = [];

        TreePath::walk($doc, function (array $node, array $path, int $depth) use (&$out, &$parents): void {
            $id = (string) ( $node['id'] ?? '' );
            $parent = $depth > 1 ? $parents[$depth - 1] ?? null : null;
            $parents[$depth] = $id;
            $class = $this->registry->get((string) ( $node['type'] ?? '' ));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
            // A frame block's place and layout condition: the Site tab groups and filters by them.
            $placement = array_filter(
                ['region' => $settings['region'] ?? null, 'show' => $settings['show'] ?? null],
                static fn(mixed $value): bool => is_string($value) && $value !== '',
            );

            $out[] = $placement
            + [
                'id' => $id,
                'type' => (string) ( $node['type'] ?? '' ),
                'hidden' => !empty($node['hidden']),
                'system' => $class !== null && $class::meta()->system,
                'variant' => (string) ( $node['variant'] ?? 'default' ),
                'parent' => $parent,
                'children' => array_values(array_map(
                    static fn(array $child): string => (string) ( $child['id'] ?? '' ),
                    array_filter(TreePath::childrenOf($node), is_array(...)),
                )),
            ];
        });

        return $out;
    }

    /** Page settings dialog values; zones have no meta. */
    private static function meta(array $doc): array
    {
        $meta = is_array($doc['meta'] ?? null) ? $doc['meta'] : [];
        $seo = is_array($meta['seo'] ?? null) ? $meta['seo'] : [];

        return [
            'title' => is_string($meta['title'] ?? null) ? $meta['title'] : '',
            'slug' => is_string($meta['slug'] ?? null) ? $meta['slug'] : '',
            'seo_title' => is_string($seo['title'] ?? null) ? $seo['title'] : '',
            'description' => is_string($seo['description'] ?? null) ? $seo['description'] : '',
            'noindex' => !empty($seo['noindex']),
        ];
    }

    private function label(array $entry): string
    {
        $type = (string) ( $entry['type'] ?? '' );
        $class = $this->registry->get($type);

        if ($class === null) {
            return $type;
        }

        $label = __($class::meta()->label);

        return $class::meta()->system
            ? $label
            : self::title(is_array($entry['settings'] ?? null) ? $entry['settings'] : [], $label);
    }

    private static function title(array $settings, string $label): string
    {
        foreach (['title', 'heading', 'text', 'question'] as $key) {
            $value = $settings[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return mb_substr(trim($value), 0, 60);
            }
        }

        return $label;
    }

    /**
     * The draft and the live document as they compare: a published document keeps the schema of its day, so both
     * are normalised first, as `SectionPageService::isDirty` does. Either one failing to normalise compares raw.
     *
     * @return array{0: array, 1: array}
     */
    private function compared(EditSurface $target, array $doc): array
    {
        if (!$target->isPublished()) {
            return [$doc, []];
        }

        $published = $target->published();

        if ($doc === $published) {
            return [$doc, $published];
        }

        try {
            $normalizer = new DocumentNormalizer($this->registry);

            return (
                $target->zone() === ''
                    ? [$normalizer->normalize($doc), $normalizer->normalize($published)]
                    : [$normalizer->normalizeZone($doc), $normalizer->normalizeZone($published)]
            );
        } catch (SectionDocumentException) {
            return [$doc, $published];
        }
    }

    private function changes(array $draft, array $published): array
    {
        $before = self::index($published);
        $after = self::index($draft);

        $added = count(array_diff_key($after, $before));
        $removed = count(array_diff_key($before, $after));
        $changed = 0;

        foreach ($after as $id => $entry) {
            if (isset($before[$id]) && $before[$id] !== $entry) {
                $changed++;
            }
        }

        return ['added' => $added, 'removed' => $removed, 'changed' => $changed];
    }

    private static function index(array $doc): array
    {
        $out = [];

        foreach (is_array($doc['sections'] ?? null) ? $doc['sections'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['id'] ?? null)) {
                $out[$entry['id']] = $entry;
            }
        }

        return $out;
    }
}
