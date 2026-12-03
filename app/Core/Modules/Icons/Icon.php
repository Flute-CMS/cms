<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons;

use Illuminate\Support\HtmlString;
use Stringable;

class Icon extends HtmlString implements Stringable
{
    private static array $renderCache = [];

    public function isEmpty()
    {
        return empty($this->html);
    }

    public function setAttributes(iterable $attributes): static
    {
        if ($this->isEmpty()) {
            return $this;
        }

        $attrs = array_filter(is_array($attributes) ? $attributes : iterator_to_array($attributes), 'is_string');
        $cacheKey = md5($this->html . serialize($attrs));

        if (isset(self::$renderCache[$cacheKey])) {
            $this->html = self::$renderCache[$cacheKey];

            return $this;
        }

        // Attributes are injected at the front of the tag, and HTML keeps the
        // FIRST of a duplicate pair — so anything injected silently overrides
        // what the icon itself declares. Outline sets (lucide, tabler) ship
        // `fill="none"` and draw with a stroke; overriding that with the
        // default `fill="currentColor"` turns every closed shape into a blob.
        $declared = [];

        if (preg_match('/<svg\b[^>]*/i', $this->html, $tag) === 1) {
            preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=/', $tag[0], $names);
            $declared = array_map('strtolower', $names[1]);
        }

        $attrParts = [];
        foreach ($attrs as $key => $value) {
            if (in_array(strtolower((string) $key), $declared, true)) {
                continue;
            }

            $attrParts[] = htmlspecialchars($key, ENT_QUOTES) . '="' . htmlspecialchars($value, ENT_QUOTES) . '"';
        }

        if (!empty($attrParts)) {
            $inject = ' ' . implode(' ', $attrParts);
            $this->html = preg_replace('/<svg\b/i', '<svg' . $inject, $this->html, 1);
        }

        if (count(self::$renderCache) >= 2000) {
            self::$renderCache = [];
        }
        self::$renderCache[$cacheKey] = $this->html;

        return $this;
    }

    public function __toString(): string
    {
        return $this->toHtml() ?? '';
    }
}
