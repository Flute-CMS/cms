<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\Modules\Studio\Freeform\FreeformIcons;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;

/**
 * Authored component definitions in the `components` site layer: `{key: {label, html, css, fields: [{slot, label, default}]}}`. A save lands in the DRAFT, with its own undo revision.
 * Sanitized on the way in and on render: the layer may come back from a journal or a version snapshot.
 */
final class ComponentStore
{
    public const LAYER = 'components';

    public const MAX_COMPONENTS = 40;

    public const MAX_CSS = 16_384;

    public const KEY_PATTERN = '/^[a-z][a-z0-9-]{1,39}$/';

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly ?ComponentSources $sources = null,
    ) {
    }

    /** @return array<string, array{label: string, html: string, css: string, fields: list<array{slot: string, label: string, default: mixed}>, map: array<string, string>}> what this request renders: the draft in Studio, else the published layer */
    public function all(): array
    {
        try {
            /** @var SiteView $view */
            $view = app(SiteView::class);
            $layer = $view->current()->layer(self::LAYER);
        } catch (\Throwable) {
            return [];
        }

        return self::defined(is_array($layer) ? $layer : []);
    }

    /** @return array<string, array{label: string, html: string, css: string, fields: list<array{slot: string, label: string, default: mixed}>, map: array<string, string>}> */
    public function drafts(): array
    {
        $draft = $this->layers->get(self::LAYER)['draft'];

        return self::defined(is_array($draft) ? $draft : []);
    }

    /**
     * Validate and write one definition into the draft (new key or replace).
     *
     * @param array<array-key, mixed> $input {key, label, html, css?, fields?}
     * @return array{key: string, before: int, after: int}
     * @throws \InvalidArgumentException reason as message
     */
    public function save(array $input, ?int $revision = null): array
    {
        $key = self::string($input['key'] ?? null);
        $definition = self::definition($input);
        $row = $this->layers->get(self::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException('key: lowercase latin letters, digits and dashes, 2-40 chars');
        }

        if (!isset($draft[$key]) && count($draft) >= self::MAX_COMPONENTS) {
            throw new \InvalidArgumentException('too many components (' . self::MAX_COMPONENTS . ')');
        }

        $draft[$key] = $definition;
        $before = $revision ?? $row['revision'];

        return ['key' => $key, 'before' => $before, 'after' => $this->layers->write(self::LAYER, $draft, $before)];
    }

    /**
     * Drops the draft components `<prefix>-…` that are not in `$keep` (a rebuilt page leaves none behind).
     *
     * @param list<string> $keep
     */
    public function prune(string $prefix, array $keep): void
    {
        $row = $this->layers->get(self::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];
        $left = array_filter(
            $draft,
            static fn(string $key): bool => !str_starts_with($key, $prefix . '-') || in_array($key, $keep, true),
            ARRAY_FILTER_USE_KEY,
        );

        if (count($left) !== count($draft)) {
            $this->layers->write(self::LAYER, $left, $row['revision']);
        }
    }

    /**
     * The owner's name for a component, or the component gone (`$label` null; the caller checks no page places it).
     *
     * @return array{before: int, after: int}
     * @throws \InvalidArgumentException `label` (empty) or `missing`
     */
    public function relabel(string $key, ?string $label, int $revision): array
    {
        $draft = $this->layers->get(self::LAYER)['draft'];
        $entry = is_array($draft) ? $draft[$key] ?? null : null; // @mago-expect analysis:mixed-assignment — stored layer JSON

        if (!is_array($draft) || !is_array($entry)) {
            throw new \InvalidArgumentException('missing');
        }

        if ($label === null) {
            unset($draft[$key]);
        } elseif (( $entry['label'] = mb_substr(trim($label), 0, 60) ) === '') {
            throw new \InvalidArgumentException('label');
        } else {
            $draft[$key] = $entry;
        }

        return ['before' => $revision, 'after' => $this->layers->write(self::LAYER, $draft, $revision)];
    }

    /** Settings of a new block of this component: its key + every declared slot's default. */
    public function settings(string $key): ?array
    {
        $definition = $this->all()[$key] ?? $this->drafts()[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        $settings = ['component' => $key];

        foreach ($definition['fields'] as $field) {
            $settings[$field['slot']] = $field['default'] ?? '';
        }

        return $settings;
    }

    /** @param array<string, array{label: string, html: string, css: string, fields: list<array{slot: string, label: string, default: mixed}>, map: array<string, string>}>|null $components definitions to render from (default: what this request sees) */
    public function render(array $settings, ?array $components = null): string
    {
        $key = self::string($settings['component'] ?? null);
        $pool = $components ?? $this->all();
        $definition = $pool[$key] ?? null;

        if ($definition === null) {
            return '';
        }

        $settings = ComponentKnobs::limited($settings);
        $values = self::urls($settings);
        $source = self::string($settings['source'] ?? null);
        // `fill=1`: a list drawn for N cards never shows fewer — the static cards past the live rows stay.
        $fill = preg_match('/(?:^|\s)fill=1(?:\s|$)/', $source) === 1;
        $rows = $this->live(trim((string) preg_replace('/(?:^|\s)fill=1(?=\s|$)/', '', $source)));

        if ($rows !== []) {
            // Live rows lay over the static items by position: a card keeps its own picture (a mode card's art);
            // every word and number comes from the source.
            $static = is_array($values['items'] ?? null) ? array_values($values['items']) : [];
            $values['items'] = array_map(
                static fn(array $row, int $i): array => array_merge(
                    // Static words are blanked (a stale counter beside a live name would lie); only the picture
                    // stays, the cards' pictures in turn when there are more rows than cards.
                    is_array($static[$i % max(1, count($static))] ?? null)
                        ? array_merge(
                            array_fill_keys(array_keys($static[$i % count($static)]), ''),
                            array_intersect_key($static[$i % count($static)], ['image' => 1]),
                        )
                        : [],
                    // Common names a generic card reads (`title`, `image`, `badge`) for rows that call them otherwise;
                    // an authored card names its own (`map`: item slot => row field, FreeformSlots).
                    array_filter(
                        array_filter(
                            array_map(
                                static fn(string $field): mixed => $row[$field] ?? null,
                                is_array($definition['map'] ?? null) ? $definition['map'] : [],
                            ),
                            static fn($v): bool => $v !== null,
                        )
                        + $row
                        + array_filter(
                            [
                                'title' => $row['name'] ?? null,
                                'image' => $row['avatar'] ?? null,
                                'badge' => $row['rank'] ?? null,
                            ],
                            static fn($v): bool => $v !== null,
                        ),
                        static fn($v): bool => $v !== '' && $v !== null,
                    ),
                ),
                $rows,
                array_keys($rows),
            );

            if ($fill && count($rows) < count($static)) {
                $values['items'] = [...$values['items'], ...array_slice($static, count($rows))];
            }

            $values += array_filter(
                $rows[0],
                static fn(string $name): bool => str_starts_with($name, 'root_'),
                ARRAY_FILTER_USE_KEY,
            );
        }

        try {
            $html = ComponentMarkup::fill(
                ComponentMarkup::clean($definition['html'], ComponentSection::VARIANT_ATTRIBUTES),
                $values,
                ComponentKnobs::parts($settings),
            );
            // A whole-feed value of a source this component is not bound to has nothing to print: never the raw token.
            $html = (string) preg_replace('/\{\{root_[a-z0-9_]+\}\}/', '', $html);
            $html = FreeformIcons::render(ComponentMarkup::dropEmptyImages(ComponentMarkup::safeUrls($html)));

            if (trim(self::string($settings['source'] ?? null)) === '') {
                // Nothing changes between two renders without a data source: no polling.
                $html = (string) preg_replace('/\sdata-lx-live="[^"]*"/', '', $html);
            }
        } catch (\InvalidArgumentException) {
            return '';
        }

        $scope = '[data-studio-component="' . $key . '"]';
        $css = CustomCssSanitizer::rendered(
            $definition['css'],
            self::MAX_CSS,
            $scope,
            $components === null && self::published(),
        );
        // The block is the containing box of its own overlays (an authored card's art and words in layers).
        $css = $css === '' ? '' : $scope . '{position:relative}' . $css;

        // The outer box takes the block's column (`.fs[data-fs-block] > *`) and tells the canvas the block
        // is filled (a `card` slot); the inner one is the component's own `&`, free of the column rules.
        return (
            ( $css === '' ? '' : '<style>' . str_replace('</', '<\/', $css) . '</style>' )
            . '<div class="studio-component" data-fs-slot="card"><div data-studio-component="'
            . $key
            . '"'
            . ComponentKnobs::attributes($settings, array_column($definition['fields'], 'slot'))
            // the editor names the block by its component, not by the first words inside
            . ( $components === null ? '' : ' data-studio-label="' . htmlspecialchars($definition['label']) . '"' )
            . '>'
            . $html
            . '</div></div>'
            . ( str_contains($html, 'data-lx-') ? ComponentBehaviours::assets() : '' )
        );
    }

    /** @return list<array<string, scalar>> rows of the block's `source` binding; [] = keep the static items */
    private function live(mixed $binding): array
    {
        if (!is_string($binding) || trim($binding) === '') {
            return [];
        }

        try {
            $sources = $this->sources ?? app(ComponentSources::class);

            return $sources instanceof ComponentSources ? $sources->bound($binding) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array{label: string, html: string, css: string, fields: list<array{slot: string, label: string, default: mixed}>}
     * @throws \InvalidArgumentException
     */
    public static function definition(array $input): array
    {
        $label = mb_substr(trim(self::string($input['label'] ?? null)), 0, 60);
        $html = ComponentMarkup::clean(self::string($input['html'] ?? null), ComponentSection::VARIANT_ATTRIBUTES);

        if ($label === '' || $html === '') {
            throw new \InvalidArgumentException('label and html are required (html is empty after sanitizing)');
        }

        try {
            $css = CustomCssSanitizer::sanitize(self::string($input['css'] ?? null), self::MAX_CSS);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException(
                'css: ' . $e->getMessage() . ' (no @import, no remote url(), balanced braces, ≤ 16 KB)',
            );
        }

        return [
            'label' => $label,
            'html' => $html,
            'css' => $css,
            'fields' => ComponentFields::parse($input['fields'] ?? []),
            'map' => self::map($input['map'] ?? []),
        ];
    }

    /**
     * Item slot => field of the bound source's rows (an authored card that reads `name` into its `title`).
     *
     * @return array<string, string>
     */
    private static function map(mixed $raw): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored or tool JSON
        foreach (is_array($raw) ? $raw : [] as $slot => $field) {
            if (
                in_array($slot, ComponentSection::rowSlots(), true)
                && is_string($field)
                && preg_match('/^[a-z][a-z0-9_]{0,30}$/', $field) === 1
            ) {
                $out[$slot] = $field;
            }
        }

        return $out;
    }

    /** @return array<string, array{label: string, html: string, css: string, fields: list<array{slot: string, label: string, default: mixed}>, map: array<string, string>}> */
    private static function defined(array $layer): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — the stored layer is untyped JSON
        foreach ($layer as $key => $definition) {
            if (!is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1 || !is_array($definition)) {
                continue;
            }

            $out[$key] = [
                'label' => self::string($definition['label'] ?? null) ?: $key,
                'html' => self::string($definition['html'] ?? null),
                'css' => self::string($definition['css'] ?? null),
                'fields' => ComponentFields::stored($definition['fields'] ?? null),
                'map' => self::map($definition['map'] ?? []),
            ];
        }

        return $out;
    }

    /** Image slots hold a stored asset path: the markup needs its URL. */
    private static function urls(array $values): array
    {
        // @mago-expect analysis:mixed-assignment — block settings are untyped
        foreach ($values as $key => $value) {
            if (( $key === 'image' || $key === 'background' ) && is_string($value) && $value !== '') {
                $values[$key] = function_exists('url') ? (string) url($value) : '/' . $value;
            } elseif (is_array($value)) {
                $values[$key] = array_map(static fn(mixed $row): mixed => is_array($row)
                    ? self::urls($row)
                    : $row, $value);
            }
        }

        return $values;
    }

    private static function published(): bool
    {
        try {
            return app(SiteView::class)->current() instanceof PublishedSite;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
