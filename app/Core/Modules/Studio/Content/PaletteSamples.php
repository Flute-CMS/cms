<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * A filled-in node per block type for palette thumbnails, so a preview shows the block's real look.
 * A block with starter content (Section::starter) previews as it lands; layout blocks follow a small recipe.
 */
final class PaletteSamples
{
    public const ROWS = 2;

    private const DEPTH = 2;

    private const ICON = 'sl.linear.star';

    // A daylight photo: the starter placeholder is a dark blur that reads as nothing on a light card.
    private const IMAGE = 'assets/img/maps/730/de_mirage.webp';

    /** '@key' values are sample texts (the $sample closure); anything else is literal. */
    private const TITLE = ['type' => 'ui.heading', 'settings' => ['text' => '@heading', 'level' => 'h3']];

    private const TEXT = ['type' => 'ui.text'];

    private const RECIPES = [
        'ui.image' => ['settings' => ['image' => self::IMAGE]],
        'layout.grid' => [
            'settings' => ['min' => '14'],
            'children' => [
                [
                    'type' => 'layout.card',
                    'children' => [
                        ['type' => 'ui.heading', 'settings' => ['text' => '@title_1', 'level' => 'h4']],
                        self::TEXT,
                    ],
                ],
                [
                    'type' => 'layout.card',
                    'children' => [
                        ['type' => 'ui.heading', 'settings' => ['text' => '@title_2', 'level' => 'h4']],
                        self::TEXT,
                    ],
                ],
                [
                    'type' => 'layout.card',
                    'children' => [
                        ['type' => 'ui.heading', 'settings' => ['text' => '@title_3', 'level' => 'h4']],
                        self::TEXT,
                    ],
                ],
            ],
        ],
        'layout.row' => [
            'children' => [
                ['type' => 'layout.stack', 'children' => [self::TITLE, self::TEXT]],
                ['type' => 'ui.image', 'settings' => ['image' => self::IMAGE, 'ratio' => '4-3']],
            ],
        ],
        'layout.stack' => ['children' => [self::TITLE, self::TEXT, self::TEXT]],
        'layout.card' => [
            'children' => [
                ['type' => 'ui.heading', 'settings' => ['text' => '@title_1', 'level' => 'h4']],
                self::TEXT,
            ],
        ],
        'layout.section' => ['settings' => ['title' => '@heading'], 'children' => [self::TEXT]],
        'layout.panel' => ['children' => [self::TEXT]],
        'layout.tab' => ['children' => [self::TEXT]],
    ];

    private readonly \Closure $sample;

    /**
     * @param \Closure(string): string $label field key → human label
     * @param ?\Closure(string): string $sample sample key (heading, title_1…, text) → sample text
     */
    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly \Closure $label,
        ?\Closure $sample = null,
    ) {
        $this->sample = $sample ?? $label;
    }

    /**
     * @param array<array-key, mixed>|null $spec a recipe entry; null = the type's own recipe, if any
     *
     * @return array<string, mixed> empty for an unknown type
     *
     * @mago-ignore analysis:mixed-assignment — recipe values are literals of any type
     */
    public function node(string $type, int $depth = 0, string $suffix = '', ?array $spec = null): array
    {
        $class = $this->registry->get($type);

        if ($class === null) {
            return [];
        }

        $node = [
            'id' => 'sample-' . str_replace('.', '-', $type) . '-' . $depth . $suffix,
            'type' => $type,
            'settings' => [],
        ];

        $spec ??= self::RECIPES[$type] ?? [];

        // A block with starter content previews exactly what an insert lands; others are filled with their labels.
        if ($depth === 0 && $class::starter() !== []) {
            $node['settings'] = $class::defaultSettings();
        } else {
            foreach ($class::fields() as $field) {
                $node['settings'][$field->key()] = $this->value($field);
            }
        }

        foreach (is_array($spec['settings'] ?? null) ? $spec['settings'] : [] as $key => $value) {
            $node['settings'][$key] = is_string($value) && str_starts_with($value, '@')
                ? $this->sample(substr($value, 1))
                : $value;
        }

        $children = $this->recipeChildren(
            is_array($spec['children'] ?? null) ? $spec['children'] : [],
            $depth,
            $suffix,
        );

        if ($children !== []) {
            $node['children'] = $children;
        } elseif ($class::accepts() !== [] && $depth < self::DEPTH) {
            $child = $this->childType($class::accepts());
            $node['children'] = [];

            for ($i = 0; $i < self::ROWS && $child !== null; $i++) {
                $node['children'][] = $this->node($child, $depth + 1, '-' . $i);
            }
        }

        return $node;
    }

    /**
     * @param array<mixed> $specs
     *
     * @return list<array<string, mixed>> children the registry knows; none when any is missing
     *
     * @mago-ignore analysis:mixed-assignment — recipe entries are untyped constants
     */
    private function recipeChildren(array $specs, int $depth, string $suffix): array
    {
        $out = [];

        foreach ($specs as $i => $spec) {
            $child = is_array($spec)
                ? $this->node((string) ( $spec['type'] ?? '' ), $depth + 1, $suffix . '-' . $i, $spec)
                : [];

            if ($child === []) {
                return [];
            }

            $out[] = $child;
        }

        return $out;
    }

    private function sample(string $key): string
    {
        return (string) ( $this->sample )($key);
    }

    private function value(Field $field): mixed
    {
        if ($field->defaultValue() !== null) {
            return $field->defaultValue();
        }

        $text = ( $this->label )($field->key());

        return match ($field->type()) {
            Field::TEXT => mb_substr($text, 0, $field->maxLength() ?? 200),
            Field::TEXTAREA => mb_substr($this->sample('text'), 0, $field->maxLength() ?? 200),
            Field::RICHTEXT => '<p>' . htmlspecialchars($this->sample('text'), ENT_QUOTES) . '</p>',
            Field::ICON => self::ICON,
            Field::LINK => '/',
            Field::SELECT => (string) ( array_key_first($field->optionsList()) ?? '' ),
            Field::NUMBER => (string) ( $field->minValue() ?? 1 ),
            Field::REPEATER => array_fill(0, self::ROWS, $this->row($field)),
            default => '',
        };
    }

    private function row(Field $field): array
    {
        $row = [];

        foreach ($field->subFields() as $sub) {
            $row[$sub->key()] = $this->value($sub);
        }

        return $row;
    }

    /** @param list<string> $accepts */
    private function childType(array $accepts): ?string
    {
        foreach ($accepts as $pattern) {
            if ($pattern === '*') {
                return $this->registry->has('ui.text') ? 'ui.text' : null;
            }

            if ($this->registry->has($pattern)) {
                return $pattern;
            }
        }

        return null;
    }
}
