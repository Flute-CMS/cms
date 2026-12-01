<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;

final class NodeSkin
{
    /**
     * Author-owned appearance of ONE node: extra classes and custom
     * CSS. CSS is stored unscoped — the node selector is applied on render, so a
     * duplicated node does not inherit the original's selector.
     *
     * @param array<string, string> $errors
     */
    public static function of(array $entry, string $path, array &$errors): array
    {
        $clean = [];

        $classes = self::classes($entry['classes'] ?? null);
        if ($classes !== '') {
            $clean['classes'] = $classes;
        }

        $css = self::css($entry['css'] ?? null, CustomCssSanitizer::MAX_BLOCK, "{$path}.css", $errors);
        if ($css !== '') {
            $clean['css'] = $css;
        }

        return $clean;
    }

    /** @param array<string, string> $errors */
    public static function css(mixed $raw, int $max, string $path, array &$errors): string
    {
        if (!is_string($raw) || trim($raw) === '') {
            return '';
        }

        try {
            return CustomCssSanitizer::sanitize($raw, $max);
        } catch (\InvalidArgumentException $e) {
            $errors[$path] = $e->getMessage();

            return '';
        }
    }

    /** Class names only — a class attribute is not a place for markup. */
    private static function classes(mixed $raw): string
    {
        if (!is_string($raw)) {
            return '';
        }

        $out = [];
        foreach (preg_split('/\s+/', trim($raw)) ?: [] as $class) {
            if (preg_match('/^-?[A-Za-z_][A-Za-z0-9_-]{0,48}$/', $class) === 1) {
                $out[] = $class;
            }

            if (count($out) >= 6) {
                break;
            }
        }

        return implode(' ', $out);
    }
}
