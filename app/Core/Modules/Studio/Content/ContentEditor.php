<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\Columns;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Renderer\BlockOverrideLocator;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Components\ComponentSection;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Presets\BlockPreset;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

final class ContentEditor
{
    public const OPS = [
        'add',
        'remove',
        'move',
        'duplicate',
        'toggle',
        'settings',
        'axis',
        'axis-reset',
        'variant',
        'preset',
        'visibility',
        'css',
        'meta',
        'document',
        'motion',
        'paste',
        'swap',
        'bulk',
        'beside',
    ];

    /** Custom CSS is code on the visitor's page, so it needs its own right. */
    public const CSS_PERMISSION = 'sections.css';

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly PresetRegistry $presets,
    ) {
    }

    public function apply(EditSurface $target, string $op, array $input, int $revision): int
    {
        if (!in_array($op, self::OPS, true)) {
            throw SectionDocumentException::of(['op' => 'unknown']);
        }

        // A shell zone is laid out by the theme's regions, not by columns of its own.
        if ($op === 'beside' && str_starts_with($target->zone(), 'shell.')) {
            throw SectionDocumentException::of(['op' => 'not_allowed']);
        }

        if ($op === 'meta' && $target instanceof EditTarget) {
            PageMeta::guardDraftSlug($target, $input);
        }

        $before = $target->draft();
        $after = $this->mutate($before, $op, $input);
        HtmlSection::guard(
            is_array($before['sections'] ?? null) ? $before['sections'] : [],
            is_array($after['sections'] ?? null) ? $after['sections'] : [],
            HtmlSection::mayWrite(),
        );

        return $target->saveDraft($after, $revision);
    }

    public function saveAsPreset(EditSurface $target, string $sectionId, string $label): BlockPreset
    {
        $doc = $target->draft();
        $entry = DraftOps::entry($doc, $sectionId);
        $type = (string) ( $entry['type'] ?? '' );
        $class = $this->registry->get($type);

        if ($class === null || $class::opaqueSettings()) {
            throw SectionDocumentException::of(['type' => 'unknown']);
        }

        return $this->presets->saveBlock(
            $type,
            $label,
            RecipeResolver::style($entry, $class::axes(), $this->presets->presetValues($entry)),
        );
    }

    private function mutate(array $doc, string $op, array $input): array
    {
        $id = self::text($input, 'section');

        // A block that leaves a column must not leave an empty column or a one-column row behind.
        if (in_array($op, ['move', 'remove', 'bulk', 'beside', 'paste'], true)) {
            $after = $this->moved($doc, $op, $id, $input);
            $row = Columns::rowAround($doc, $id);

            return Columns::tidy($doc, $after, $row !== '' && Columns::rowAround($after, $id) === $row ? $row : '');
        }

        return match ($op) {
            'add' => $this->add(
                $doc,
                self::text($input, 'type'),
                self::target($doc, $input),
                self::text($input, 'preset'),
            ),
            'duplicate' => DraftOps::duplicateSection($doc, $id),
            'toggle' => DraftOps::toggleSection($doc, $id),
            'settings' => DraftOps::applySettings($doc, $id, self::merged($doc, $id, $input, 'settings')),
            'axis' => DraftOps::setAxis($doc, $id, self::text($input, 'axis'), self::text($input, 'value')),
            'axis-reset' => DraftOps::resetAxis($doc, $id, self::text($input, 'axis')),
            'variant' => $this->variant($doc, $id, self::text($input, 'variant')),
            'preset' => $this->preset($doc, $id, self::text($input, 'preset')),
            'visibility' => DraftOps::setVisibility($doc, $id, self::merged($doc, $id, $input, 'visibility')),
            'css' => self::css($doc, $id, $input),
            'meta' => PageMeta::fromInput($doc, $input),
            'motion' => DraftOps::setMotion($doc, $id, self::payload($input, 'motion')),
            'swap' => $this->swap($doc, $id, $input),
            default => self::document($doc, self::payload($input, 'doc')),
        };
    }

    private function moved(array $doc, string $op, string $id, array $input): array
    {
        return match ($op) {
            'remove' => DraftOps::removeSection($doc, $id),
            'move' => Columns::unwrapped($doc, self::move($doc, $id, $input), $id),
            'paste' => $this->paste($doc, $input),
            'beside' => Columns::beside($doc, $id, self::text($input, 'target'), self::text($input, 'side')),
            default => BulkOps::apply($doc, self::text($input, 'action'), array_values(self::payload($input, 'ids'))),
        };
    }

    /** The normalizer drops an unknown variant to `default`, so the op itself refuses one. */
    private function variant(array $doc, string $id, string $variant): array
    {
        $class = $this->registry->get((string) ( DraftOps::entry($doc, $id)['type'] ?? '' ));

        if (
            $class !== null
            && !in_array($variant, $class::variants(), true)
            && !( BlockOverrideLocator::locate()?->knows($class::key(), $variant) ?? false )
        ) {
            throw SectionDocumentException::of(['variant' => 'unknown']);
        }

        return DraftOps::setVariant($doc, $id, $variant);
    }

    private function paste(array $doc, array $input): array
    {
        $after = self::text($input, 'after');
        $parent = self::text($input, 'parent');
        $clipboard = new BlockClipboard($this->registry);
        $nodes = $clipboard->accept(
            self::payload($input, 'nodes'),
            BlockClipboard::parentType($doc, $after, $parent),
            user()->can(self::CSS_PERMISSION),
        );

        return $clipboard->paste($doc, $nodes, $after, $parent, self::index($input));
    }

    private function swap(array $doc, string $id, array $input): array
    {
        $clipboard = new BlockClipboard($this->registry);
        $parent = BlockClipboard::parentType($doc, $id, '');
        $nodes = $clipboard->accept(self::payload($input, 'nodes'), $parent, user()->can(self::CSS_PERMISSION));

        return $clipboard->swap($doc, $id, $nodes, isset($input['targets']) ? self::payload($input, 'targets') : []);
    }

    private static function merged(array $doc, string $id, array $input, string $key): array
    {
        $entry = DraftOps::entry($doc, $id);
        $current = is_array($entry[$key] ?? null) ? $entry[$key] : [];

        return array_replace($current, self::payload($input, $key));
    }

    /**
     * The right is checked here — this is the only entry point for both.
     */
    private static function css(array $doc, string $id, array $input): array
    {
        if (!user()->can(self::CSS_PERMISSION)) {
            throw SectionDocumentException::of(['css' => 'denied']);
        }

        $css = self::text($input, 'css');

        if ($id === '') {
            return DraftOps::updateMeta($doc, ['css' => $css] + ( is_array($doc['meta'] ?? null) ? $doc['meta'] : [] ));
        }

        $classes = array_key_exists('classes', $input) ? self::text($input, 'classes') : null;

        return DraftOps::setNodeStyle($doc, $id, $classes, $css);
    }

    /**
     * @return array{parent: string, index: ?int}
     */
    private static function target(array $doc, array $input): array
    {
        $after = self::text($input, 'after');

        if ($after === '') {
            return ['parent' => self::text($input, 'parent'), 'index' => self::index($input)];
        }

        $path = TreePath::require($doc, $after);
        $parent = count($path) > 1 ? (string) ( TreePath::at($doc, array_slice($path, 0, -1))['id'] ?? '' ) : '';

        return ['parent' => $parent, 'index' => $path[count($path) - 1] + 1];
    }

    /**
     * The target index is read from the document WITHOUT the moved node —
     * otherwise dragging a node down inside its own parent lands one slot short.
     */
    private static function move(array $doc, string $id, array $input): array
    {
        $target = self::target(DraftOps::without($doc, $id), $input);

        return DraftOps::moveSection($doc, $id, $target['index'] ?? 0, $target['parent']);
    }

    /** @param array{parent: string, index: ?int} $target */
    private function add(array $doc, string $type, array $target, string $key): array
    {
        $class = $this->registry->get($type);

        if ($class === null || $class::opaqueSettings() || $class::meta()->system) {
            throw SectionDocumentException::of(['type' => 'unknown']);
        }

        $parent = $target['parent'];
        if ($parent !== '') {
            $parentClass = $this->registry->get((string) ( DraftOps::entry($doc, $parent)['type'] ?? '' ));

            if ($parentClass === null || !$parentClass::acceptsChild($type)) {
                throw SectionDocumentException::of(['type' => 'not_allowed']);
            }
        }

        if ($type === RowSection::key() && $key === '') {
            return Columns::add($doc, $parent, $target['index']);
        }

        if ($type === ComponentSection::KEY) {
            /** @var ComponentStore $components */
            $components = app(ComponentStore::class);
            $settings = $components->settings($key) ?? throw SectionDocumentException::of(['preset' => 'unknown']);

            return DraftOps::addSection($doc, $type, $settings, $class::schemaVersion(), $target['index'], [], $parent);
        }

        $preset = $key === '' ? null : $this->known($type, $key);
        $settings = $class::defaultSettings();

        return DraftOps::addSection(
            $doc,
            $type,
            $preset === null ? $settings : array_replace($settings, $preset->settings),
            $class::schemaVersion(),
            $target['index'],
            $preset === null ? [] : $preset->base(),
            $parent,
        );
    }

    private function preset(array $doc, string $id, string $key): array
    {
        if ($key === '') {
            return DraftOps::resetPreset($doc, $id);
        }

        $entry = DraftOps::entry($doc, $id);
        $preset = $this->known((string) ( $entry['type'] ?? '' ), $key);

        return DraftOps::applyPreset($doc, $id, $preset->key, $preset->version);
    }

    private function known(string $type, string $key): BlockPreset
    {
        $preset = $this->presets->blocks($type)[$key] ?? null;

        if (!$preset instanceof BlockPreset) {
            throw SectionDocumentException::of(['preset' => 'unknown']);
        }

        return $preset;
    }

    private static function document(array $doc, array $replacement): array
    {
        if (!is_array($replacement['sections'] ?? null)) {
            throw SectionDocumentException::of(['doc' => 'invalid']);
        }

        DraftOps::assertSystemIntact($doc, $replacement);

        $doc['sections'] = user()->can(self::CSS_PERMISSION)
            ? $replacement['sections']
            : self::keepCss($replacement['sections'], self::cssById($doc['sections'] ?? []));

        // Translations travel with the snapshot that carries them (DocumentTranslations);
        // an older snapshot without any keeps today's.
        if (array_key_exists(DocumentTranslations::KEY, $replacement)) {
            $doc[DocumentTranslations::KEY] = $replacement[DocumentTranslations::KEY];
        }

        // The CSS sheet does not travel: it is gated by its own right and restored only through its op.
        return PageMeta::fromSnapshot($doc, $replacement['meta'] ?? null);
    }

    /**
     * Node CSS and classes are gated by their own right (the `css` op): without it a whole-document
     * write keeps each node's current ones (none for new nodes).
     *
     * @param array<string, array<string, string>> $current
     */
    private static function keepCss(array $nodes, array $current): array
    {
        foreach ($nodes as $i => $node) {
            if (!is_array($node)) {
                continue;
            }

            unset($node['css'], $node['classes']);
            $node += $current[(string) ( $node['id'] ?? '' )] ?? [];

            if (is_array($node[TreePath::CHILDREN] ?? null)) {
                $node[TreePath::CHILDREN] = self::keepCss($node[TreePath::CHILDREN], $current);
            }

            $nodes[$i] = $node;
        }

        return $nodes;
    }

    /** @return array<string, array<string, string>> node id => its non-empty `css` / `classes` */
    private static function cssById(mixed $nodes): array
    {
        $map = [];

        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (!is_array($node)) {
                continue;
            }

            $style = array_filter(
                array_intersect_key($node, ['css' => true, 'classes' => true]),
                static fn(mixed $value): bool => is_string($value) && $value !== '',
            );

            if ($style !== [] && isset($node['id'])) {
                $map[(string) $node['id']] = $style;
            }

            $map += self::cssById($node[TreePath::CHILDREN] ?? []);
        }

        return $map;
    }

    private static function payload(array $input, string $key): array
    {
        $raw = $input[$key] ?? null;

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        if (!is_array($decoded)) {
            throw SectionDocumentException::of([$key => 'invalid']);
        }

        return $decoded;
    }

    private static function text(array $input, string $key): string
    {
        $value = $input[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function index(array $input): ?int
    {
        $value = $input['index'] ?? null;

        return is_numeric($value) ? max(0, (int) $value) : null;
    }
}
