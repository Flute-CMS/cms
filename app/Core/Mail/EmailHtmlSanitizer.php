<?php

declare(strict_types = 1);

namespace Flute\Core\Mail;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list sanitizer for admin-authored e-mail bodies.
 *
 * Unknown tags are unwrapped (their text survives), dangerous ones are dropped
 * with their content, every attribute outside the allow-list goes — including
 * `style`, `class` and `on*`. Styling is re-applied from the layout via
 * $styles, which is the only way CSS reaches the markup.
 */
final class EmailHtmlSanitizer
{
    private const TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'a',
        'ul',
        'ol',
        'li',
        'h1',
        'h2',
        'h3',
        'h4',
        'blockquote',
        'hr',
        'code',
        'pre',
        'span',
        'div',
        'img',
        'table',
        'thead',
        'tbody',
        'tr',
        'th',
        'td',
    ];

    private const DROP = [
        'script',
        'style',
        'iframe',
        'frame',
        'frameset',
        'object',
        'embed',
        'applet',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'option',
        'svg',
        'math',
        'template',
        'noscript',
        'link',
        'meta',
        'base',
        'head',
        'title',
        'video',
        'audio',
        'source',
        'canvas',
    ];

    private const ATTRS = [
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    /**
     * @param array<string, string> $styles tag => inline CSS applied after cleaning
     */
    public function clean(string $html, array $styles = []): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="flute-mail-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('flute-mail-root');
        if (!$root instanceof DOMElement) {
            return '';
        }

        $this->walk($root, $styles);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    public static function isSafeUrl(string $url, bool $image = false): bool
    {
        // Browsers ignore control chars and whitespace inside a scheme ("java\tscript:").
        $normalized = strtolower((string) preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($url)));

        if ($normalized === '') {
            return false;
        }

        if (str_starts_with($normalized, '//')) {
            return false;
        }

        if (str_starts_with($normalized, '/') || !$image && str_starts_with($normalized, '#')) {
            return true;
        }

        $allowed = $image ? ['http:', 'https:'] : ['http:', 'https:', 'mailto:'];
        foreach ($allowed as $scheme) {
            if (str_starts_with($normalized, $scheme)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $styles
     */
    private function walk(DOMNode $node, array $styles): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);

                continue;
            }

            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }

            $this->walk($child, $styles);

            if (!in_array($tag, self::TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $this->cleanAttributes($child, $tag);

            if (isset($styles[$tag])) {
                $child->setAttribute('style', $styles[$tag]);
            }
        }
    }

    private function cleanAttributes(DOMElement $el, string $tag): void
    {
        $allowed = self::ATTRS[$tag] ?? [];

        foreach (iterator_to_array($el->attributes ?? []) as $attr) {
            $name = strtolower($attr->nodeName);

            if (!in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->nodeName);

                continue;
            }

            if (( $name === 'href' || $name === 'src' ) && !self::isSafeUrl($attr->nodeValue ?? '', $name === 'src')) {
                $el->removeAttribute($attr->nodeName);
            }
        }

        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener');
        }
    }
}
