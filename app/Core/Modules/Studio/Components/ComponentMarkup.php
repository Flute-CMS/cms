<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Support\UrlSanitizer;
use Flute\Core\Modules\Studio\Components\Forms\FormMarkup;

/**
 * Trust boundary for authored markup: a tag/attribute allow-list over a DOM parse; no scripts, styles, iframes or on* handlers.
 * An <svg> is cleaned by SvgMarkup, a <form> and its fields by FormMarkup.
 * Slots are escaped on render; {{&part}} is raw. Links and images only to http(s) or a local path.
 */
final class ComponentMarkup
{
    public const MAX_BYTES = 20_000;

    private const TAGS = [
        'div',
        'section',
        'article',
        'header',
        'footer',
        'aside',
        'nav',
        'figure',
        'figcaption',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'p',
        'span',
        'strong',
        'em',
        'b',
        'i',
        'u',
        's',
        'small',
        'mark',
        'time',
        'blockquote',
        'ul',
        'ol',
        'li',
        'dl',
        'dt',
        'dd',
        'a',
        'img',
        'hr',
        'br',
        'table',
        'thead',
        'tbody',
        'tr',
        'th',
        'td',
        'button',
        'kbd',
        'details',
        'summary',
    ];

    private const ATTRIBUTES = ['class', 'role', 'title', 'datetime', 'colspan', 'rowspan', 'hidden'];

    private const TAG_ATTRIBUTES = [
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'button' => ['type'],
        'details' => ['open'],
    ];

    /**
     * The only data-* attributes kept (ComponentHooks).
     */
    public const BEHAVIOURS = ComponentHooks::NAMES;

    /**
     * @param list<string> $extraAttributes
     * @param (\Closure(\DOMElement, string, ?string): void)|null $report told of every element / attribute it drops
     *        or rewrites: (element, reason, attribute name or null for the tag itself)
     * @throws \InvalidArgumentException `too_large`
     */
    public static function clean(string $html, array $extraAttributes = [], ?\Closure $report = null): string
    {
        if (strlen($html) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('too_large');
        }

        if (trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__component_root__">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__component_root__');

        if ($root === null) {
            return '';
        }

        $remove = [];
        self::walk($root, $extraAttributes, $report, $remove);

        // Removed only now: a reporter sees the parsed tree whole, so it can map every node back to the source.
        foreach ($remove as $child) {
            $child->parentNode?->removeChild($child);
        }

        SvgMarkup::restoreCase($root);
        $out = '';

        foreach ($root->childNodes as $child) {
            // @mago-expect analysis:possibly-invalid-argument — children of an element are DOMNode, never namespace nodes
            $out .= (string) $dom->saveHTML($child);
        }

        // libxml URI-escapes href/src on output: give the slot placeholders back their braces.
        $out = trim((string) preg_replace('/%7B%7B(?:%20)*([a-z][a-z0-9_]*)(?:%20)*%7D%7D/i', '{{$1}}', $out));

        // Attributes holding `{{&` were dropped in walk(), so only text gets its raw-part sigil back.
        return (string) preg_replace('/\{\{&amp;([a-z][a-z0-9_:.\-]*)\}\}/', '{{&$1}}', $out);
    }

    /**
     * {{#list}} per row, {{^k}} when k is empty ('0' is not empty); unknown keys become empty, never the raw placeholder.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string> $parts
     */
    public static function fill(string $html, array $values, array $parts = []): string
    {
        // One pass: substituted output is never re-scanned, so a value containing {{x}} stays literal.
        return (string) preg_replace_callback(
            '/\{\{([#^])([a-z][a-z0-9_]*)\}\}(.*?)\{\{\/\2\}\}|\{\{(&?)\s*([a-z][a-z0-9_]*)\s*\}\}/s',
            static function (array $m) use ($values, $parts): string {
                if ($m[1] === '') {
                    return $m[4] === '&'
                        ? $parts[$m[5]] ?? ''
                        : htmlspecialchars(
                            is_scalar($values[$m[5]] ?? null) ? (string) $values[$m[5]] : '',
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8',
                        );
                }

                $rows = self::rows($values[$m[2]] ?? null);

                if ($m[1] === '^') {
                    return $rows === [] ? self::fill($m[3], $values, $parts) : '';
                }

                $out = '';

                // @mago-expect analysis:mixed-assignment — repeater rows are untyped block settings
                foreach ($rows as $row) {
                    $out .= is_array($row) ? self::fill($m[3], $row + $values, $parts) : '';
                }

                return $out;
            },
            $html,
        );
    }

    /** @return array<array-key, mixed> */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? $value : ( is_scalar($value) && (string) $value !== '' ? [[]] : [] );
    }

    /**
     * An <img> without a usable src draws a broken picture, so it is dropped.
     */
    public static function dropEmptyImages(string $html): string
    {
        return (string) preg_replace_callback(
            '/<img\b[^>]*>/i',
            static function (array $m): string {
                $found = preg_match('/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[0], $src) === 1;
                $url = $found ? trim(html_entity_decode($src[1] . ( $src[2] ?? '' ) . ( $src[3] ?? '' ))) : '';

                return $url === '' || $url === '#' || str_starts_with(strtolower($url), 'about:') ? '' : $m[0];
            },
            $html,
        );
    }

    /**
     * Filled href/src values are data: only http(s), a local path, #, or steam:// connect links survive (href also mailto:, tel:).
     */
    public static function safeUrls(string $html): string
    {
        return SvgMarkup::safePaint((string) preg_replace_callback(
            '/\s(href|src)="([^"]*)"/i',
            static function (array $m): string {
                $url = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $ok =
                    $url === '#'
                    || UrlSanitizer::sanitize($url) !== null
                    || strtolower($m[1]) === 'href' && self::linkOnly($url)
                    || preg_match('~^steam://connect/[a-z0-9.\-]+(?::\d{1,5})?$~i', $url) === 1;

                return $ok ? $m[0] : ' ' . $m[1] . '="' . ( strtolower($m[1]) === 'href' ? '#' : '' ) . '"';
            },
            $html,
        ));
    }

    /** Link targets UrlSanitizer (shared with settings and image sources) rightly refuses for a src. */
    private static function linkOnly(string $url): bool
    {
        return (
            preg_match('~^(?:mailto:[^\s"\'<>]{1,254}|tel:\+?[0-9()./ -]{1,32}|#[A-Za-z0-9_-]{1,80})$~i', $url) === 1
        );
    }

    /**
     * @param list<string> $extraAttributes
     * @param list<\DOMNode> $remove
     */
    private static function walk(\DOMNode $node, array $extraAttributes, ?\Closure $report, array &$remove): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMComment) {
                $remove[] = $child;

                continue;
            }

            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if ($tag === 'svg') {
                SvgMarkup::walk($child, $report, $remove);

                continue;
            }

            $form = in_array($tag, FormMarkup::TAGS, true);
            $why = match (true) {
                $form => FormMarkup::refusal($child, $tag),
                in_array($tag, self::TAGS, true) => null,
                default => $tag === 'script' ? 'script_tag' : 'tag',
            };

            if ($why !== null) {
                $remove[] = $child;
                $report?->__invoke($child, $why, null);

                continue;
            }

            self::attributes($child, $tag, $extraAttributes, $report);
            self::walk($child, $extraAttributes, $report, $remove);
        }
    }

    /**
     * @param list<string> $extraAttributes
     */
    private static function attributes(
        \DOMElement $element,
        string $tag,
        array $extraAttributes,
        ?\Closure $report,
    ): void {
        $allowed = array_merge(self::ATTRIBUTES, self::TAG_ATTRIBUTES[$tag] ?? []);
        $drop = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->name);
            $value = trim($attribute->value);
            $keep = str_starts_with($name, 'aria-') || in_array($name, $allowed, true);
            // The author never talks to the server or runs code: the lint points at the hooks instead.
            $why = str_starts_with($name, 'hx-') || str_starts_with($name, 'on') ? 'scripted_attribute' : 'attribute';

            if (in_array($name, self::BEHAVIOURS, true)) {
                $refusal = ComponentHooks::refusal($name, $value);
                $keep = $refusal === null;
                $why = $refusal ?? 'value';
            }

            $form = FormMarkup::verdict($tag, $name, $value);

            if ($form !== null) {
                $keep = $form;
                $why = 'value';
            }

            if (ComponentHooks::isTwin($element, $name, $value)) {
                $keep = true;
            }

            // Keep the catalog FAQ's microdata without allowing arbitrary schema URLs or template slots.
            if ($name === 'itemscope') {
                $keep = in_array($tag, ['details', 'div'], true) && in_array($value, ['', 'itemscope'], true);
            } elseif ($name === 'itemtype') {
                $keep =
                    $tag === 'details' && $value === 'https://schema.org/Question'
                    || $tag === 'div' && $value === 'https://schema.org/Answer';
            } elseif ($name === 'itemprop') {
                $keep =
                    $tag === 'div' && $value === 'acceptedAnswer'
                    || $tag === 'span' && in_array($value, ['name', 'text'], true);
            }

            if ($name === 'data-icon') {
                // an engine icon path, or a slot holding one (FreeformIcons::render re-checks the filled value);
                // its SVG is put in on render, never markup of the author
                $keep =
                    preg_match('/^(?:[a-z]{1,8}(?:\.[a-z0-9-]{1,48}){1,3}|\{\{\s*[a-z][a-z0-9_]*\s*\}\})$/', $value)
                    === 1;
                $why = 'value';
            }

            if ($name === 'tabindex') {
                $keep =
                    preg_match('/^(?:-1|0|[1-9]\d{0,4}|\{\{\s*[a-z][a-z0-9_]*\s*\}\})$/', $value) === 1
                    && ( !ctype_digit($value) || (int) $value <= 32767 );
                $why = 'value';
            }

            if (
                in_array($name, $extraAttributes, true)
                && $name !== 'data-icon'
                && ( $name === 'id' || preg_match('/^data-[a-z0-9-]{1,40}$/', $name) === 1 )
            ) {
                $keep = preg_match('/^[A-Za-z0-9_:\-{} ]{0,80}$/', $value) === 1;
                $why = 'value';
            }

            if (preg_match('/\{\{\s*[&#^\/]/', $value) === 1) {
                // A raw part breaks out of the quotes; a section tag pairs with one in text and eats the `">`.
                $keep = false;
                $why = 'section_in_attribute';
            }

            if ($keep && ( $name === 'href' || $name === 'src' )) {
                $keep =
                    preg_match('/^\{\{\s*[a-z][a-z0-9_]*\s*\}\}$/', $value) === 1
                    || $value === '#'
                    || UrlSanitizer::sanitize($value) !== null
                    || $name === 'href' && self::linkOnly($value);
                $why = 'url';
            }

            if ($keep && $name === 'class') {
                $clean = (string) preg_replace('/[^a-zA-Z0-9\s_{}-]/', '', $value);

                if ($clean !== $value) {
                    $report?->__invoke($element, 'class', $attribute->name);
                }
                $attribute->value = $clean;
            }

            if (!$keep) {
                $drop[] = $attribute->name;
                $report?->__invoke($element, $why, $attribute->name);
            }
        }

        foreach ($drop as $name) {
            $element->removeAttribute($name);
        }

        ComponentHooks::mirror($element);
        FormMarkup::finish($element, $tag);

        if ($tag === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }
}
