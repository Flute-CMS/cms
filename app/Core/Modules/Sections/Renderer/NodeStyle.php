<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;

/** A node's author styling: its classes and its scoped CSS. */
final class NodeStyle
{
    /**
     * One step of the block CSS ladder. `:not(#fs-0)` matches every element (nothing carries that id) and weighs
     * as much as an id, so a scope ending in it beats any class-only rule: the type's look takes one step and
     * always beats the base sheet, a forked variant two, the block's own CSS three. An author never has to
     * out-specify the rule below.
     */
    public const RANK = ':not(#fs-0)';

    /** Author classes are validated on write (DocumentNormalizer::classes). */
    public static function classes(array $entry): string
    {
        $classes = trim((string) ( $entry['classes'] ?? '' ));

        return $classes === '' ? '' : ' ' . htmlspecialchars($classes, ENT_QUOTES);
    }

    /**
     * Node CSS is scoped here, not on write: the stored sheet knows nothing about
     * the node it lives on, so duplicating a node just works.
     */
    /** @param bool $memo keep the scoped sheet in the cache by content (not for a draft that changes on every edit) */
    public static function css(array $entry, string $id, bool $memo = false): string
    {
        $css = (string) ( $entry['css'] ?? '' );

        if ($css === '' || $id === '') {
            return '';
        }

        // The top of the ladder: the section sheet, the type's look and a variant all sit below.
        $scoped = CustomCssSanitizer::rendered(
            $css,
            CustomCssSanitizer::MAX_BLOCK,
            '[data-fs-id="' . $id . '"]' . str_repeat(self::RANK, 3),
            $memo,
        );

        return $scoped === '' ? '' : '<style data-fs-css="' . $id . '">' . $scoped . '</style>';
    }
}
