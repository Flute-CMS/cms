<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * The draft a check looks at: every section page's draft document, the draft
 * theme's resolved values, and two questions only the running site can answer
 * (does this path lead somewhere, which local file is this image). Checks read
 * block fields through fields(), typed by each block's own schema.
 */
final class CheckContext
{
    /**
     * @param list<array{id: int, name: string, doc: array}> $pages
     * @param array<string, mixed> $theme resolved skin values (SkinEditor::valuesOf)
     * @param \Closure(string): bool $routes an internal path leads to a page
     * @param \Closure(string): ?string $files local file behind an image URL, null = not ours
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $theme,
        private readonly SectionRegistry $sections,
        private readonly \Closure $routes,
        private readonly \Closure $files,
    ) {
    }

    public function leadsSomewhere(string $path): bool
    {
        return ( $this->routes )($path);
    }

    public function file(string $url): ?string
    {
        return ( $this->files )($url);
    }

    /**
     * Every filled-in or empty field of every block (repeater items flattened),
     * with the block it belongs to and its siblings on the same level.
     *
     * @return list<array{page: int, block: string, type: string, field: Field, value: mixed, level: array, schema: array<string, Field>}>
     * @mago-ignore analysis:mixed-assignment — documents are untyped JSON, narrowed where read
     */
    public function fields(): array
    {
        $out = [];

        foreach ($this->pages as $page) {
            $stack = is_array($page['doc']['sections'] ?? null) ? array_reverse($page['doc']['sections']) : [];

            while ($stack !== []) {
                $block = array_pop($stack);

                if (!is_array($block)) {
                    continue;
                }

                foreach (array_reverse(
                    is_array($block[TreePath::CHILDREN] ?? null) ? $block[TreePath::CHILDREN] : [],
                ) as $child) {
                    $stack[] = $child;
                }

                $class = $this->sections->get((string) ( $block['type'] ?? '' ));

                if ($class !== null && !$class::opaqueSettings()) {
                    $settings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
                    $this->level(
                        $out,
                        $page['id'],
                        (string) ( $block['id'] ?? '' ),
                        (string) $block['type'],
                        $class::fields(),
                        $settings,
                    );
                }
            }
        }

        return $out;
    }

    /**
     * @param list<array{page: int, block: string, type: string, field: Field, value: mixed, level: array, schema: array<string, Field>}> $out
     * @param array<Field> $fields
     * @mago-ignore analysis:mixed-assignment — stored settings are untyped JSON
     */
    private function level(array &$out, int $page, string $block, string $type, array $fields, array $values): void
    {
        $schema = [];

        foreach ($fields as $field) {
            $schema[$field->key()] = $field;
        }

        foreach ($schema as $key => $field) {
            $value = $values[$key] ?? null;

            if ($field->type() === Field::REPEATER) {
                foreach (is_array($value) ? $value : [] as $item) {
                    if (is_array($item)) {
                        $this->level($out, $page, $block, $type, $field->subFields(), $item);
                    }
                }

                continue;
            }

            $out[] = [
                'page' => $page,
                'block' => $block,
                'type' => $type,
                'field' => $field,
                'value' => $value,
                'level' => $values,
                'schema' => $schema,
            ];
        }
    }
}
