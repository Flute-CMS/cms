<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/** The languages a site can have: what the engine ships plus what the owner adds from this list (`lang.added`). */
final class Languages
{
    /** Code => flag file. Two-letter codes only: the browser language and the API read no more. */
    public const OFFERED = [
        'az' => 'az',
        'be' => 'by',
        'bn' => 'bd',
        'bs' => 'ba',
        'ca' => 'es-ca',
        'da' => 'dk',
        'el' => 'gr',
        'et' => 'ee',
        'fi' => 'fi',
        'hi' => 'in',
        'hr' => 'hr',
        'hu' => 'hu',
        'hy' => 'am',
        'id' => 'id',
        'is' => 'is',
        'it' => 'it',
        'ka' => 'ge',
        'kk' => 'kz',
        'ko' => 'kr',
        'ky' => 'kg',
        'lt' => 'lt',
        'lv' => 'lv',
        'mk' => 'mk',
        'mn' => 'mn',
        'ms' => 'my',
        'nl' => 'nl',
        'no' => 'no',
        'ro' => 'ro',
        'sk' => 'sk',
        'sl' => 'si',
        'sq' => 'al',
        'sr' => 'rs',
        'ta' => 'in',
        'tg' => 'tj',
        'th' => 'th',
        'tl' => 'ph',
        'tr' => 'tr',
        'vi' => 'vn',
    ];

    /** @return list<string> shipped with a full translation */
    public static function shipped(): array
    {
        return self::codes('lang.all');
    }

    /** @return list<string> every language the site knows, shipped or added */
    public static function all(): array
    {
        return array_values(array_unique([...self::shipped(), ...self::added()]));
    }

    /** @return list<string> the site's languages and the added ones visitors do not see yet, default first */
    public static function editable(): array
    {
        return array_values(array_unique([...LocaleText::locales(), ...self::added()]));
    }

    /** @return list<string> what can still be added */
    public static function addable(): array
    {
        return array_values(array_diff([...self::shipped(), ...array_keys(self::OFFERED)], self::editable()));
    }

    /** The phrases stay: adding the language again brings them back. */
    public static function remove(string $code): void
    {
        config()->set('lang.added', array_values(array_diff(self::added(), [$code])));
        config()->set('lang.available', array_values(array_diff(self::codes('lang.available'), [$code])));
        config()->saveOne('lang');
    }

    /** A hidden language stays on the list, with its progress and phrases. */
    public static function show(string $code, bool $visible): void
    {
        $available = self::codes('lang.available');
        config()->set('lang.added', array_values(array_unique([...self::added(), $code])));
        config()->set(
            'lang.available',
            array_values($visible ? array_unique([...$available, $code]) : array_diff($available, [$code])),
        );
        config()->saveOne('lang');
    }

    /** @return list<string> */
    private static function added(): array
    {
        return self::codes('lang.added');
    }

    /** @return list<string> */
    private static function codes(string $key): array
    {
        return array_values(array_filter((array) config($key, []), 'is_string'));
    }
}
