<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Decor;

final class SvgSanitizer
{
    /** Whitelist: shapes, paint servers and filters. Animation (`set`, `animate`) can rewrite hrefs, `style` can load URLs. */
    public const ELEMENTS = [
        'svg',
        'g',
        'defs',
        'symbol',
        'use',
        'title',
        'desc',
        'path',
        'circle',
        'ellipse',
        'line',
        'polyline',
        'polygon',
        'rect',
        'text',
        'tspan',
        'lineargradient',
        'radialgradient',
        'stop',
        'pattern',
        'clippath',
        'mask',
        'filter',
    ];

    private const REFERENCES = ['href', 'src'];

    public static function sanitize(string $svg): array
    {
        if (trim($svg) === '') {
            return ['svg' => '', 'removed' => 1];
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (
            !$loaded
            || $document->documentElement === null
            || strtolower($document->documentElement->localName) !== 'svg'
        ) {
            return ['svg' => '', 'removed' => 1];
        }

        $removed = 0;

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node instanceof \DOMDocumentType || $node instanceof \DOMProcessingInstruction) {
                $document->removeChild($node);
                $removed++;
            }
        }

        self::strip($document->documentElement, $removed);

        return ['svg' => (string) $document->saveXML($document->documentElement) . "\n", 'removed' => $removed];
    }

    public static function clean(string $svg): string
    {
        return (string) self::sanitize($svg)['svg'];
    }

    private static function strip(\DOMElement $element, int &$removed): void
    {
        foreach (iterator_to_array($element->childNodes) as $child) {
            if ($child instanceof \DOMProcessingInstruction) {
                $element->removeChild($child);
                $removed++;

                continue;
            }

            if (!$child instanceof \DOMElement) {
                continue;
            }

            if (!self::allowed(strtolower($child->localName))) {
                $element->removeChild($child);
                $removed++;

                continue;
            }

            self::strip($child, $removed);
        }

        self::attributes($element, $removed);
    }

    private static function allowed(string $name): bool
    {
        // Filter primitives (feGaussianBlur, feOffset, …) are inert paint.
        return in_array($name, self::ELEMENTS, true) || str_starts_with($name, 'fe') && $name !== 'feimage';
    }

    private static function attributes(\DOMElement $element, int &$removed): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            if (!$attribute instanceof \DOMAttr) {
                continue;
            }

            $name = strtolower((string) $attribute->localName);
            $value = (string) $attribute->nodeValue;

            $drop =
                str_starts_with($name, 'on')
                || $name === 'style' && self::unsafe($value)
                || in_array($name, self::REFERENCES, true) && !str_starts_with(trim($value), '#');

            if ($drop) {
                $element->removeAttributeNode($attribute);
                $removed++;
            }
        }
    }

    private static function unsafe(string $value): bool
    {
        return preg_match('/(url\s*\(|expression\s*\(|javascript\s*:|@import|behavior\s*:)/i', $value) === 1;
    }
}
