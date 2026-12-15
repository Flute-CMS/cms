<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Modules\Auth\Providers\AuthServiceProvider;

/** A button to the sign-in or sign-up page means nothing to a visitor who is already signed in. */
final class GuestLinks
{
    /**
     * Empties every `<name>_url` that leads to an auth page together with its `<name>_label`.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function strip(array $settings, string $host = ''): array
    {
        foreach ($settings as $key => $value) {
            if (
                !is_string($key)
                || !str_ends_with($key, '_url')
                || !is_string($value)
                || !self::isAuthPage($value, $host)
            ) {
                continue;
            }

            $settings[$key] = '';
            $settings[substr($key, 0, -4) . '_label'] = '';
        }

        return $settings;
    }

    private static function isAuthPage(string $url, string $host): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }

        $linkHost = strtolower((string) ( $parts['host'] ?? '' ));
        if ($linkHost !== '' && $linkHost !== strtolower($host)) {
            return false;
        }

        return AuthServiceProvider::isPage((string) ( $parts['path'] ?? '' ));
    }
}
