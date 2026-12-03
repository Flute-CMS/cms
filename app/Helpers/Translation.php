<?php

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Translation\Services\TranslationService;

if (!function_exists('__')) {
    function __(string $key, array|string $replacements = [], ?string $locale = null): string
    {
        static $translator = null;

        if ($translator === null || defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $translator = translation();
        }

        if (is_string($replacements)) {
            $default = $replacements;
            $replacements = [];
        }

        $trans = $translator->trans($key, normalize_translation_replacements($replacements), $locale);

        if ($trans === $key && isset($default)) {
            return $default;
        }

        return $trans;
    }
}

if (!function_exists('t')) {
    function t(string $key, array|string $replacements = [], ?string $locale = null): string
    {
        return __($key, $replacements, $locale);
    }
}

if (!function_exists('trans')) {
    /** Alias of {@see __()}. */
    function trans(string $key, array $replacements = [], ?string $locale = null): string
    {
        return __($key, $replacements, $locale);
    }
}

if (!function_exists('normalize_translation_replacements')) {
    function normalize_translation_replacements(array $replacements): array
    {
        foreach ($replacements as $key => $value) {
            if ($value === null || is_scalar($value)) {
                $replacements[$key] = $value;

                continue;
            }

            if ($value instanceof \Stringable) {
                $replacements[$key] = (string) $value;

                continue;
            }

            if (is_object($value)) {
                $replacement = null;

                foreach (['name', 'title', 'key', 'code', 'value', 'id'] as $property) {
                    if (isset($value->{$property}) && is_scalar($value->{$property})) {
                        $replacement = (string) $value->{$property};

                        break;
                    }
                }

                $replacements[$key] =
                    $replacement ?? ( method_exists($value, 'getName') ? (string) $value->getName() : $value::class );

                continue;
            }

            $replacements[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return $replacements;
    }
}

if (!function_exists('trans_choice')) {
    function trans_choice(string $key, int|float $number, array $replacements = [], ?string $locale = null): string
    {
        unset($replacements['count']);

        $line = \Flute\Core\Modules\Translation\Services\PluralForms::oneOrRest(
            __($key, ['count' => $number] + $replacements, $locale),
            $number,
        );

        return str_replace([':count', '%count%'], (string) $number, $line);
    }
}

if (!function_exists('transValue')) {
    // @mago-expect lint:function-name — a public helper themes and modules call by this name.
    /**
     * Resolve a translatable value (JSON or plain string) for the current locale.
     * JSON is an object keyed by locale, e.g. {"en":"Home","de":"Startseite"}; a plain string is returned as is.
     *
     * Fallback chain: requested locale → site default → site languages in lang.available order → any → ''
     * (an empty per-locale entry counts as missing)
     *
     * @param  mixed        $value   Raw DB value (string, array, or null)
     * @param  string|null  $locale  Override locale (null = current)
     * @return string
     */
    function transValue(mixed $value, ?string $locale = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Plain string that is NOT JSON
        if (is_string($value)) {
            if ($value[0] !== '{') {
                // If looks like a translation key (e.g. "def.home"), try __() for backward compat
                if (str_contains($value, '.') && !str_contains($value, ' ')) {
                    $translated = __($value, [], $locale);
                    if ($translated !== $value) {
                        return $translated;
                    }
                }

                return $value;
            }

            $decoded = json_decode($value, true);

            if (!is_array($decoded)) {
                return $value;
            }

            $value = $decoded;
        }

        if (!is_array($value)) {
            return (string) $value;
        }

        return LocaleText::pick($value, $locale);
    }
}

if (!function_exists('transConfig')) {
    // @mago-expect lint:function-name — a public helper themes and modules call by this name.
    /**
     * Admin-translated config text in the visitor's language, falling back to the default-language value.
     */
    function transConfig(string $key, ?string $locale = null): string
    {
        return LocaleText::configText($key, $locale);
    }
}

if (!function_exists('translation')) {
    function translation(): TranslationService
    {
        static $service = null;

        // A worker rebuilds this service for every request; the copy kept here would be the first visitor's.
        if ($service === null || defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $service = app(TranslationService::class);
        }

        return $service;
    }
}

if (!function_exists('getLocale')) {
    // @mago-expect lint:function-name — a public helper themes and modules call by this name.
    function getLocale(): string
    {
        return translation()->getLocale();
    }
}
