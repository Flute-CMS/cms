<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

/**
 * A look that starts from a clean slate. The section sheet styles a block through its `fs-…` classes, so a
 * template that keeps them keeps the base look: pseudo-elements, hover states and grids no rule of the look
 * mentions. Renaming the classes in the template and in the look's own CSS takes the block out of the base
 * sheet, and only the look's CSS is left. The wrapper is not part of a template: its section spacing stays.
 */
final class FreshLook
{
    public const PREFIX = 'own-';

    /** Classes that carry a field's value (image focus, fill): they keep working under any look. */
    private const KEPT = 'fx-|fy-|fill-|v-';

    /** @return array{template: string, css: string} */
    public static function of(string $type, string $template, string $css): array
    {
        // The wrapper's own class may stand in a selector (`&.fs-hero`): it is not renamed.
        $kept = self::KEPT . '|' . preg_quote(substr(self::root($type), 3), '/') . '(?![\w-])';

        return [
            'template' => (string) preg_replace_callback(
                '/(\sclass\s*=\s*)(["\'])(.*?)\2/s',
                static fn(array $m): string => (
                    $m[1] . $m[2] . preg_replace('/(?<![\w-])fs-(?!' . $kept . ')/', self::PREFIX, $m[3]) . $m[2]
                ),
                $template,
            ),
            'css' => (string) preg_replace('/(?<![\w-])\.fs-(?!' . $kept . ')/', '.' . self::PREFIX, $css),
        ];
    }

    /** Whether the template still has a class the base sheet styles. */
    public static function based(string $type, string $template): bool
    {
        return self::of($type, $template, '')['template'] !== $template;
    }

    private static function root(string $type): string
    {
        return 'fs-' . str_replace('.', '-', $type);
    }
}
