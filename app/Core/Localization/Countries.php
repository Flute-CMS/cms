<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/**
 * Countries the site has a flag for (`public/assets/img/langs/<iso>.svg`), by ISO 3166-1 alpha-2 code:
 * the options of a country picker. Names come from ext-intl in the given language; without it, the code.
 */
final class Countries
{
    private const DIR = 'assets/img/langs/';

    /** @return array<string, string> upper-case code => name, by name */
    public static function names(?string $locale = null): array
    {
        $locale ??= app()->getLang();
        $names = [];
        $intl = class_exists(\Locale::class);
        foreach (glob(BASE_PATH . 'public/' . self::DIR . '??.svg') ?: [] as $file) {
            $code = strtoupper(basename($file, '.svg'));
            $name = $intl ? \Locale::getDisplayRegion('-' . $code, $locale) : false;
            // With intl a code it cannot name is a language flag (en, ja, zh), not a country.
            if ($intl && ( !is_string($name) || $name === '' || $name === $code )) {
                continue;
            }
            $names[$code] = is_string($name) && $name !== '' ? $name : $code;
        }
        asort($names, SORT_LOCALE_STRING);

        return $names;
    }

    /** @return array<string, string> upper-case code => its flag (a path under `public/`), for every country of {@see names()} */
    public static function flags(): array
    {
        $flags = [];
        foreach (array_keys(self::names('en')) as $code) {
            $flags[$code] = self::DIR . strtolower($code) . '.svg';
        }

        return $flags;
    }

    /** The flag of a country code (a path under `public/`), or null when the site has none. */
    public static function flag(string $code): ?string
    {
        $file = self::DIR . strtolower($code) . '.svg';

        return preg_match('/\A[a-z]{2}\z/i', $code) === 1 && is_file(BASE_PATH . 'public/' . $file) ? $file : null;
    }
}
