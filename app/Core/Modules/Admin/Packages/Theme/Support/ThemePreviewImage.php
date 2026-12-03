<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Support;

/**
 * A theme's own `preview.webp`: inactive themes cannot render live, so the card shows this picture.
 */
final class ThemePreviewImage
{
    public static function file(string $key): ?string
    {
        if (preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $key) !== 1) {
            return null;
        }

        $file = path('app/Themes/' . $key . '/preview.webp');

        return is_file($file) ? $file : null;
    }

    public static function url(string $key): ?string
    {
        $file = self::file($key);

        return $file === null ? null : url('admin/themes/' . $key . '/preview.webp') . '?v=' . filemtime($file);
    }
}
