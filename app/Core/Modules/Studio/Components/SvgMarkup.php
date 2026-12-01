<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

/**
 * The SVG part of ComponentMarkup: drawing elements and presentation attributes only. No script, style,
 * foreignObject, animation, image or link; a reference (`href`, `url()`) may only point at an id of the
 * page itself. Everything here is shown to every visitor.
 */
final class SvgMarkup
{
    /** lower case as libxml parses it => the name SVG needs */
    private const ELEMENTS = [
        'g' => 'g',
        'path' => 'path',
        'circle' => 'circle',
        'ellipse' => 'ellipse',
        'rect' => 'rect',
        'line' => 'line',
        'polyline' => 'polyline',
        'polygon' => 'polygon',
        'defs' => 'defs',
        'lineargradient' => 'linearGradient',
        'radialgradient' => 'radialGradient',
        'stop' => 'stop',
        'clippath' => 'clipPath',
        'mask' => 'mask',
        'pattern' => 'pattern',
        'use' => 'use',
        'title' => 'title',
        'text' => 'text',
        'tspan' => 'tspan',
    ];

    /** Elements that hold words: their only child elements are tspan (inside text). */
    private const WORDS = ['title', 'text', 'tspan'];

    private const ATTRIBUTES = [
        'viewbox' => 'viewBox',
        'preserveaspectratio' => 'preserveAspectRatio',
        'width' => 'width',
        'height' => 'height',
        'x' => 'x',
        'y' => 'y',
        'x1' => 'x1',
        'y1' => 'y1',
        'x2' => 'x2',
        'y2' => 'y2',
        'cx' => 'cx',
        'cy' => 'cy',
        'r' => 'r',
        'rx' => 'rx',
        'ry' => 'ry',
        'fx' => 'fx',
        'fy' => 'fy',
        'fr' => 'fr',
        'dx' => 'dx',
        'dy' => 'dy',
        'd' => 'd',
        'points' => 'points',
        'pathlength' => 'pathLength',
        'offset' => 'offset',
        'transform' => 'transform',
        'gradientunits' => 'gradientUnits',
        'gradienttransform' => 'gradientTransform',
        'spreadmethod' => 'spreadMethod',
        'patternunits' => 'patternUnits',
        'patterncontentunits' => 'patternContentUnits',
        'patterntransform' => 'patternTransform',
        'clippathunits' => 'clipPathUnits',
        'maskunits' => 'maskUnits',
        'maskcontentunits' => 'maskContentUnits',
        'textlength' => 'textLength',
        'lengthadjust' => 'lengthAdjust',
        'fill' => 'fill',
        'fill-opacity' => 'fill-opacity',
        'fill-rule' => 'fill-rule',
        'stroke' => 'stroke',
        'stroke-width' => 'stroke-width',
        'stroke-linecap' => 'stroke-linecap',
        'stroke-linejoin' => 'stroke-linejoin',
        'stroke-dasharray' => 'stroke-dasharray',
        'stroke-dashoffset' => 'stroke-dashoffset',
        'stroke-miterlimit' => 'stroke-miterlimit',
        'stroke-opacity' => 'stroke-opacity',
        'opacity' => 'opacity',
        'color' => 'color',
        'stop-color' => 'stop-color',
        'stop-opacity' => 'stop-opacity',
        'clip-path' => 'clip-path',
        'clip-rule' => 'clip-rule',
        'mask' => 'mask',
        'text-anchor' => 'text-anchor',
        'dominant-baseline' => 'dominant-baseline',
        'font-size' => 'font-size',
        'font-weight' => 'font-weight',
        'font-family' => 'font-family',
        'font-style' => 'font-style',
        'letter-spacing' => 'letter-spacing',
        'vector-effect' => 'vector-effect',
        'shape-rendering' => 'shape-rendering',
        'paint-order' => 'paint-order',
        'visibility' => 'visibility',
        'class' => 'class',
        'role' => 'role',
        'focusable' => 'focusable',
        'id' => 'id',
        'href' => 'href',
        'xlink:href' => 'href',
    ];

    /** Presentation attributes CSS reads `url()` from: after a fill only a local `url(#id)` stays. */
    private const PAINT = ['fill', 'stroke', 'clip-path', 'mask'];

    private const SLOT = '\{\{\s*[a-z][a-z0-9_]*\s*\}\}';

    // A hyphen keeps an id off every JavaScript identifier: `id="flute"` would shadow window.flute.
    private const ID = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)+$/';

    private const REFERENCE = '/^#[a-z][a-z0-9]*(?:-[a-z0-9]+)+$/';

    /**
     * Cleans one <svg> element and everything in it; what goes is added to $remove like ComponentMarkup::walk does.
     *
     * @param list<\DOMNode> $remove
     */
    public static function walk(\DOMElement $svg, ?\Closure $report, array &$remove): void
    {
        self::attributes($svg, $report);
        self::children($svg, $report, $remove);
    }

    /**
     * libxml lower-cases every name; `linearGradient` and `viewBox` must come back as SVG spells them.
     * Run after the removals: renaming replaces nodes the lint reporter maps by identity.
     */
    public static function restoreCase(\DOMElement $root): void
    {
        foreach (iterator_to_array($root->getElementsByTagName('svg')) as $svg) {
            foreach ([$svg, ...iterator_to_array($svg->getElementsByTagName('*'))] as $element) {
                self::rename($element);
            }
        }
    }

    /**
     * A filled `{{slot}}` is data: a paint value that is not a colour, a number or a local `url(#id)` is dropped.
     */
    public static function safePaint(string $html): string
    {
        return (string) preg_replace_callback(
            '/\s(' . implode('|', self::PAINT) . ')="([^"]*)"/',
            static function (array $m): string {
                $value = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return self::paintValue($value) ? $m[0] : '';
            },
            $html,
        );
    }

    /** @param list<\DOMNode> $remove */
    private static function children(\DOMElement $parent, ?\Closure $report, array &$remove): void
    {
        $parentTag = strtolower($parent->tagName);

        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMCdataSection) {
                $remove[] = $child;

                continue;
            }

            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            $words = in_array($parentTag, self::WORDS, true);
            $allowed = isset(self::ELEMENTS[$tag]) && ( !$words || $tag === 'tspan' && $parentTag !== 'title' );

            if (!$allowed) {
                $remove[] = $child;
                $report?->__invoke($child, $tag === 'script' ? 'script_tag' : 'tag', null);

                continue;
            }

            self::attributes($child, $report);
            self::children($child, $report, $remove);
        }
    }

    private static function attributes(\DOMElement $element, ?\Closure $report): void
    {
        $drop = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = trim($attribute->value);
            $why = str_starts_with($name, 'on') ? 'scripted_attribute' : 'attribute';
            $keep = false;

            if (isset(self::ATTRIBUTES[$name]) || str_starts_with($name, 'aria-')) {
                $why = 'value';
                $keep = match (self::ATTRIBUTES[$name] ?? 'aria') {
                    'id' => preg_match(self::ID, $value) === 1 && strlen($value) <= 40,
                    'href' => preg_match(self::REFERENCE, $value) === 1 && strlen($value) <= 41,
                    'class' => preg_match('/^[a-zA-Z0-9\s_{}-]{0,200}$/', $value) === 1,
                    'aria' => strlen($value) <= 200,
                    'd', 'points' => self::value($value, 8000),
                    default => self::value($value, 200),
                };
            }

            if (preg_match('/\{\{\s*[&#^\/]/', $value) === 1) {
                // a raw part breaks out of the quotes; a section tag pairs with one in text and eats the `">`
                $keep = false;
                $why = 'section_in_attribute';
            }

            if (!$keep) {
                $drop[] = $attribute;
                $report?->__invoke($element, $why, $attribute->nodeName);
            }
        }

        foreach ($drop as $attribute) {
            $element->removeAttributeNode($attribute);
        }
    }

    /**
     * Numbers, words, colours, path data and `url(#id)`; a slot may stand anywhere in it. No quote, angle bracket,
     * colon, backslash (a CSS escape spells `url(`), semicolon or brace outside a slot; `/` for `rgb(0 0 0 / 50%)`.
     */
    private static function value(string $value, int $max): bool
    {
        $bare = (string) preg_replace('/' . self::SLOT . '/', '', $value);

        return strlen($value) <= $max && self::paintValue($bare);
    }

    private static function paintValue(string $value): bool
    {
        if (preg_match('/^[A-Za-z0-9#%.,()\s+\-_\/]*$/', $value) !== 1) {
            return false;
        }

        $urls = preg_match_all('/url\s*\(/i', $value);
        // any id: a filled `{{&part}}` (engine markup, `url(#paint0_linear)`) passes safePaint() too
        $local = preg_match_all('/url\(#[A-Za-z][\w.-]*\)/', $value);

        return $urls === $local;
    }

    /** A fresh element, so the namespace declarations libxml keeps apart from the attributes are left behind too. */
    private static function rename(\DOMElement $element): void
    {
        if ($element->ownerDocument === null) {
            return;
        }

        $tag = strtolower($element->tagName);
        $renamed = $element->ownerDocument->createElement(self::ELEMENTS[$tag] ?? $tag);

        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->nodeName);

            // removeAttribute() cannot take `xmlns:*` off an HTML-parsed element; the copy simply leaves it out
            if (isset(self::ATTRIBUTES[$name]) || str_starts_with($name, 'aria-')) {
                $renamed->setAttribute(self::ATTRIBUTES[$name] ?? $name, $attribute->value);
            }
        }

        while ($element->firstChild !== null) {
            $renamed->appendChild($element->firstChild);
        }

        $element->parentNode?->replaceChild($renamed, $element);
    }
}
