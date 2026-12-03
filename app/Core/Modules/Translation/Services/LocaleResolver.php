<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Flute\Core\Localization\Languages;

/**
 * Single place for locale negotiation. Stateless: every method derives its result from its arguments only.
 */
final class LocaleResolver
{
    /**
     * Pick the first candidate present in the available locales list.
     *
     * @param array<int,string> $available
     * @param array<int,mixed>  $candidates ordered by priority (request → cookie → app → config)
     */
    public static function resolve(array $available, array $candidates, string $default): string
    {
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && in_array($candidate, $available, true)) {
                return $candidate;
            }
        }

        return $default;
    }

    /**
     * Determine a reasonable single fallback locale: prefer 'en', otherwise the first available locale that differs
     * from the current one. An added language has no files, so it never backs another and always has one behind it.
     *
     * @param array<int,string> $available
     */
    public static function primaryFallback(array $available, string $current): ?string
    {
        if ($current !== 'en' && in_array('en', $available, true)) {
            return 'en';
        }

        foreach ($available as $locale) {
            if ($locale !== $current && !isset(Languages::OFFERED[$locale])) {
                return $locale;
            }
        }

        return isset(Languages::OFFERED[$current]) ? 'en' : null;
    }

    /**
     * Validate a locale switch requested by the user (?lang= query parameter).
     *
     * @param array<int,string> $available
     * @phpstan-assert-if-true string $requested
     */
    public static function isValidSwitch(mixed $requested, array $available): bool
    {
        return is_string($requested) && $requested !== '' && in_array($requested, $available, true);
    }
}
