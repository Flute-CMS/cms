<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Support;

/**
 * Colour schemes a theme ships, read from its folder so inactive themes show theirs too.
 */
final class ThemeSkins
{
    /** @return list<array{label: string, colors: list<string>}> */
    public static function for(string $key): array
    {
        if (preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $key) !== 1) {
            return [];
        }

        $mode = request()->cookies->get('theme') === 'light' ? 'light' : 'dark';
        $skins = [];

        foreach (glob(path('app/Themes/' . $key . '/presets/skin/*.json')) ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data) || !is_array($data['values'] ?? null)) {
                continue;
            }

            $colors = [];
            foreach (['background', 'surface', 'accent', 'foreground'] as $token) {
                $value = $data['values'][$token][$mode] ?? $data['values'][$token] ?? null;
                if (is_string($value) && preg_match('/^#[0-9a-f]{3,8}$/i', $value) === 1) {
                    $colors[] = $value;
                }
            }

            $label = self::label($key, (string) ( $data['label'] ?? basename($file, '.json') ));
            $skins[] = ['label' => $label, 'colors' => $colors];
        }

        return $skins;
    }

    /** A `theme.*` key belongs to the theme's own dictionary, which only the active theme has loaded. */
    private static function label(string $theme, string $label): string
    {
        if (!str_starts_with($label, 'theme.')) {
            return $label;
        }

        foreach ([app()->getLang(), 'en'] as $locale) {
            $file = path('app/Themes/' . $theme . '/lang/' . basename((string) $locale) . '.json');
            $words = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $word = is_array($words) ? $words[substr($label, 6)] ?? null : null;

            if (is_string($word) && $word !== '') {
                return $word;
            }
        }

        return $label;
    }
}
