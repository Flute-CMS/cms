<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

/** What {@see Parser} lets through of the HTML it was given or has produced. */
final class HtmlSanitizer
{
    /** Tags of the block containers and the only classes each may carry. */
    private const BLOCK_CLASSES = [
        'details' => ['md-spoiler'],
        'summary' => [],
        'aside' => ['md-callout', 'md-callout--note', 'md-callout--warning', 'md-callout--tip'],
        'figure' => ['md-figure'],
        'figcaption' => [],
    ];

    /** @param bool $remoteImages false = a picture of another host is shown as a link to it */
    public function __construct(
        private readonly bool $remoteImages = true,
    ) {
    }

    /**
     * Strips dangerous tags, attributes, and URI schemes.
     */
    public function sanitize(string $html): string
    {
        $allowedTags = [
            'p',
            'br',
            'strong',
            'em',
            'u',
            's',
            'a',
            'img',
            'h1',
            'h2',
            'h3',
            'h4',
            'h5',
            'h6',
            'ul',
            'ol',
            'li',
            'blockquote',
            'pre',
            'code',
            'table',
            'thead',
            'tbody',
            'tr',
            'th',
            'td',
            'hr',
            'div',
            'span',
            'sub',
            'sup',
            'mark',
            ...array_keys(self::BLOCK_CLASSES),
        ];

        $allowedAttributes = [
            'a' => ['href', 'title', 'target', 'rel', 'class'],
            'img' => ['src', 'alt', 'title', 'width', 'height', 'class'],
            'td' => ['colspan', 'rowspan', 'class'],
            'th' => ['colspan', 'rowspan', 'class'],
            'div' => ['class'],
            'span' => ['class', 'style'],
            'pre' => ['class'],
            'code' => ['class'],
            'blockquote' => ['class'],
            'p' => ['class'],
            'ul' => ['class'],
            'ol' => ['class'],
            'li' => ['class'],
            'h1' => ['class'],
            'h2' => ['class'],
            'h3' => ['class'],
            'h4' => ['class'],
            'h5' => ['class'],
            'h6' => ['class'],
            'table' => ['class'],
            'mark' => ['class', 'style'],
            'details' => ['class'],
            'aside' => ['class'],
            'figure' => ['class'],
        ];

        $dom = new DOMDocument();
        $dom->encoding = 'UTF-8';
        $previousLibxmlState = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__sanitize_root__">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);

        foreach ($dom->childNodes as $item) {
            if ($item->nodeType === XML_PI_NODE) {
                $dom->removeChild($item);

                break;
            }
        }

        $this->sanitizeNode($dom->documentElement, $allowedTags, $allowedAttributes);

        $root = $dom->getElementById('__sanitize_root__');
        if (!$root) {
            return '';
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    /**
     * Allow only color/background-color declarations with safe values
     * (hex #abc/#aabbcc, rgb()/rgba(), or basic named colors).
     */
    private function sanitizeStyleAttribute(string $style): string
    {
        $declarations = explode(';', $style);
        $kept = [];
        foreach ($declarations as $decl) {
            $decl = trim($decl);
            if ($decl === '') {
                continue;
            }
            $parts = explode(':', $decl, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $prop = strtolower(trim($parts[0]));
            $value = trim($parts[1]);
            if (!in_array($prop, ['color', 'background-color'], true)) {
                continue;
            }
            if (preg_match('/[\\\\\\(\\)<>"\\\'`]/', $value) && !preg_match('/^(rgb|rgba|hsl|hsla)\\(/i', $value)) {
                continue;
            }
            $isHex = (bool) preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value);
            $isFunc = (bool) preg_match('/^(?:rgb|rgba|hsl|hsla)\\(\\s*[0-9.,%\\s\\/]+\\)$/i', $value);
            $isName = (bool) preg_match('/^[a-z]{3,20}$/i', $value);
            if (!$isHex && !$isFunc && !$isName) {
                continue;
            }
            $kept[] = $prop . ': ' . $value;
        }

        return implode('; ', $kept);
    }

    private function sanitizeNode(
        DOMNode $node,
        array $allowedTags,
        array $allowedAttributes,
    ): void {
        $nodesToRemove = [];
        $imagesToLink = [];

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $tagName = strtolower($child->tagName);

                // The sanitize root is the documentElement and never a child here, so no id
                // exemption: `<script id="__sanitize_root__">` used to survive this check.
                if (!in_array($tagName, $allowedTags, true)) {
                    $nodesToRemove[] = $child;

                    continue;
                }

                $attrsToRemove = [];
                $urls = [];
                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->name);

                    if (str_starts_with($attrName, 'on')) {
                        $attrsToRemove[] = $attr->name;

                        continue;
                    }

                    $tagAllowed = $allowedAttributes[$tagName] ?? [];
                    if (!in_array($attrName, $tagAllowed, true)) {
                        $attrsToRemove[] = $attr->name;

                        continue;
                    }

                    if ($attrName === 'style') {
                        $cleanStyle = $this->sanitizeStyleAttribute($attr->value);
                        if ($cleanStyle === '') {
                            $attrsToRemove[] = $attr->name;

                            continue;
                        }
                        $attr->value = $cleanStyle;
                        continue;
                    }

                    if ($attrName === 'class') {
                        $cleanClass = preg_replace('/[^a-zA-Z0-9\s_-]/', '', $attr->value);
                        if (isset(self::BLOCK_CLASSES[$tagName])) {
                            $cleanClass = implode(' ', array_intersect(
                                preg_split('/\s+/', (string) $cleanClass, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                                self::BLOCK_CLASSES[$tagName],
                            ));
                        }
                        if ($cleanClass === '') {
                            $attrsToRemove[] = $attr->name;

                            continue;
                        }
                        $attr->value = $cleanClass;
                    }

                    if (in_array($attrName, ['colspan', 'rowspan'], true)) {
                        $numVal = (int) $attr->value;
                        if ($numVal < 1 || $numVal > 20) {
                            $attrsToRemove[] = $attr->name;

                            continue;
                        }
                    }
                    if (in_array($attrName, ['width', 'height'], true)) {
                        if (!preg_match('/^\d{1,4}(%)?$/', trim($attr->value))) {
                            $attrsToRemove[] = $attr->name;

                            continue;
                        }
                    }

                    if (in_array($attrName, ['href', 'src'], true)) {
                        $url = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', self::decodeEntities($attr->value)));

                        if (!self::safeUrl($url, $tagName === 'img' && $attrName === 'src')) {
                            $attrsToRemove[] = $attr->name;

                            continue;
                        }

                        $urls[$attr->name] = $url;
                    }
                }

                foreach ($urls as $attrName => $url) {
                    $child->setAttribute($attrName, $url);
                }

                foreach ($attrsToRemove as $attrName) {
                    $child->removeAttribute($attrName);
                }

                // Restrict target to _blank only; remove other values (_top, _parent can enable framing attacks)
                if ($tagName === 'a' && $child->hasAttribute('target')) {
                    if (strtolower($child->getAttribute('target')) !== '_blank') {
                        $child->removeAttribute('target');
                    }
                }

                if ($tagName === 'a' && $child->hasAttribute('target')) {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }

                if ($tagName === 'img' && !$this->remoteImages && $this->isRemote($child->getAttribute('src'))) {
                    $link = $node->ownerDocument->createElement('a');
                    $link->setAttribute('href', $child->getAttribute('src'));
                    $link->setAttribute('target', '_blank');
                    $link->setAttribute('rel', 'noopener noreferrer nofollow');
                    $link->appendChild($node->ownerDocument->createTextNode(
                        trim($child->getAttribute('alt')) ?: $child->getAttribute('src'),
                    ));
                    $imagesToLink[] = [$child, $link];

                    continue;
                }

                $this->sanitizeNode($child, $allowedTags, $allowedAttributes);
            } elseif ($child instanceof DOMComment) {
                $nodesToRemove[] = $child;
            }
        }

        foreach ($imagesToLink as [$image, $link]) {
            $node->replaceChild($link, $image);
        }

        foreach ($nodesToRemove as $removeNode) {
            if ($removeNode instanceof DOMElement) {
                $textContent = $removeNode->textContent;
                if ($textContent !== '') {
                    $textNode = $node->ownerDocument->createTextNode($textContent);
                    $node->replaceChild($textNode, $removeNode);
                } else {
                    $node->removeChild($removeNode);
                }
            } else {
                $node->removeChild($removeNode);
            }
        }
    }

    private static function decodeEntities(string $value): string
    {
        for ($pass = 0; $pass < 3; $pass++) {
            $previous = $value;
            $value = (string) preg_replace_callback(
                '/&#(x[0-9a-f]{1,6}|[0-9]{1,7});?/i',
                static fn(array $m): string => (
                    mb_chr($m[1][0] === 'x' || $m[1][0] === 'X' ? (int) hexdec(substr($m[1], 1)) : (int) $m[1], 'UTF-8')
                    ?: ''
                ),
                $value,
            );
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($value === $previous) {
                break;
            }
        }

        return $value;
    }

    private static function safeUrl(string $url, bool $image): bool
    {
        $probe = strtolower((string) preg_replace('/[\x00-\x20\x7F]|\x{A0}/u', '', $url));

        if ($probe === '' || preg_match('~^[/\\\\]{2}~', $probe) === 1) {
            return false;
        }

        if (preg_match('~^([a-z][a-z0-9+.\-]*):~', $probe, $m) !== 1) {
            return true;
        }

        return (
            in_array($m[1], ['http', 'https', 'mailto'], true)
            || $image
            && preg_match('~^data:image/(?:png|jpe?g|gif|webp);base64,~', $probe) === 1
        );
    }

    private function isRemote(string $src): bool
    {
        $src = (string) preg_replace('/[\\x00-\\x20]+/', '', $src);
        $host = parse_url($src, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            // `https:evil.example/x.png` has no host for parse_url, yet a browser resolves it against the scheme.
            return preg_match('/^(?!data:)[a-z][a-z0-9+.\\-]*:/i', $src) === 1;
        }

        $site = function_exists('config') ? (string) config('app.url') : '';
        $own = parse_url($site, PHP_URL_HOST);

        // Another port of this host is another server.
        return (
            !is_string($own)
            || strcasecmp($host, $own) !== 0
            || parse_url($src, PHP_URL_PORT) !== parse_url($site, PHP_URL_PORT)
        );
    }
}
