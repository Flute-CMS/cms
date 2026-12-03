<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Support;

use Flute\Core\Api\OAuth\OAuthScopes;
use Flute\Core\Api\Scope\ScopeRegistry;

final class OAuthClientOptions
{
    /**
     * Picker options: the human title first, the scope string as the hint.
     *
     * @return array<string, array{label: string, desc: string}>
     */
    public static function scopeOptions(): array
    {
        $options = [];

        foreach (OAuthScopes::CATALOGUE as $scope => $title) {
            $key = 'admin-api-integrations.oauth.scopes.' . $scope;
            $label = __($key);
            $options[$scope] = ['label' => $label === $key ? (string) $title : $label, 'desc' => (string) $scope];
        }

        foreach (app(ScopeRegistry::class)->all() as $descriptor) {
            $options[$descriptor['scope']] = [
                'label' => (string) $descriptor['title'],
                'desc' => (string) $descriptor['scope'],
            ];
        }

        return $options;
    }

    /** @return array<string, string> value => label */
    public static function grantOptions(): array
    {
        $options = [];
        foreach (['authorization_code', 'refresh_token', 'client_credentials'] as $grant) {
            $options[$grant] = __('admin-api-integrations.oauth.grants.' . $grant);
        }

        return $options;
    }

    /**
     * Keep only scopes this server actually recognises (OIDC or a live resource
     * scope), deduped and re-indexed.
     *
     * @param mixed $requested
     * @return list<string>
     */
    public static function sanitizeScopes(mixed $requested): array
    {
        $registry = app(ScopeRegistry::class);
        $oidc = OAuthScopes::all();
        $clean = [];

        foreach ((array) $requested as $scope) {
            if (!is_string($scope)) {
                continue;
            }

            $scope = trim($scope);
            if ($scope === '' || in_array($scope, $clean, true)) {
                continue;
            }

            if (in_array($scope, $oidc, true) || $registry->has($scope)) {
                $clean[] = $scope;
            }
        }

        return $clean;
    }

    /**
     * @param mixed $requested
     * @return list<string>
     */
    public static function sanitizeGrants(mixed $requested): array
    {
        $allowed = array_keys(self::grantOptions());
        $clean = [];

        foreach ((array) $requested as $grant) {
            if (is_string($grant) && in_array($grant, $allowed, true) && !in_array($grant, $clean, true)) {
                $clean[] = $grant;
            }
        }

        return $clean === [] ? ['authorization_code'] : $clean;
    }

    /**
     * @param mixed $raw newline/comma separated redirect URIs
     * @return list<string>
     */
    public static function sanitizeRedirects(mixed $raw): array
    {
        $clean = [];
        foreach (self::redirectLines($raw) as $uri) {
            if (!in_array($uri, $clean, true) && self::isAcceptedRedirect($uri)) {
                $clean[] = $uri;
            }
        }

        return $clean;
    }

    /** Whether a typed redirect URI would be dropped by {@see self::sanitizeRedirects()}. */
    public static function hasRejectedRedirect(mixed $raw): bool
    {
        foreach (self::redirectLines($raw) as $uri) {
            if (!self::isAcceptedRedirect($uri)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function redirectLines(mixed $raw): array
    {
        $lines = ( is_array($raw) ? $raw : preg_split('/[\r\n,]+/', (string) $raw) ) ?: [];

        return array_values(array_filter(
            array_map(static fn(mixed $line): string => trim(is_scalar($line) ? (string) $line : ''), $lines),
            static fn(string $uri): bool => $uri !== '',
        ));
    }

    private static function isAcceptedRedirect(string $uri): bool
    {
        return filter_var($uri, FILTER_VALIDATE_URL) !== false && self::isSafeRedirect($uri);
    }

    private static function isSafeRedirect(string $uri): bool
    {
        return \Flute\Core\Database\Entities\OAuthClient::isSafeRedirect($uri);
    }

    public static function generateClientId(): string
    {
        return 'client_' . bin2hex(random_bytes(8));
    }

    public static function generateSecret(): string
    {
        return 'secret_' . bin2hex(random_bytes(24));
    }
}
