<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

/**
 * Hooks an overridden template must keep so the block's JS keeps working:
 * required ids, required data-* attributes, and optional ones a template may use.
 */
final class BlockContract
{
    /**
     * @param list<string> $ids
     * @param list<string> $hooks
     * @param list<string> $optional
     */
    public function __construct(
        public readonly array $ids = [],
        public readonly array $hooks = [],
        public readonly array $optional = [],
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /** @return list<string> */
    public function attributes(): array
    {
        return array_values(array_unique(array_merge($this->ids === [] ? [] : ['id'], $this->hooks, $this->optional)));
    }

    /**
     * Checked on the parsed DOM: text or another attribute's value that mentions a hook does not count.
     *
     * @return list<string>
     */
    public function missing(string $html): array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $ids = [];
        $names = [];

        foreach ($dom->getElementsByTagName('*') as $element) {
            foreach ($element->attributes ?? [] as $attribute) {
                $names[strtolower($attribute->name)] = true;

                if (strtolower($attribute->name) === 'id') {
                    $ids[$attribute->value] = true;
                }
            }
        }

        $out = [];

        foreach ($this->ids as $id) {
            if (!isset($ids[$id])) {
                $out[] = '#' . $id;
            }
        }

        foreach ($this->hooks as $hook) {
            if (!isset($names[strtolower($hook)])) {
                $out[] = '[' . $hook . ']';
            }
        }

        return $out;
    }
}
