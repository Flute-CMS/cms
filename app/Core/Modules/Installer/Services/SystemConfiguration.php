<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Services\EncryptService;

class SystemConfiguration
{
    public function initSystem(): void
    {
        if (!empty(config()->get('app.key'))) {
            return;
        }

        $appKey = $this->generateAppKey();
        $timezone = $this->detectTimezone();

        $this->saveSettings($appKey, $timezone);
    }

    protected function generateAppKey(): string
    {
        return base64_encode(EncryptService::generateKey('aes-256-cbc'));
    }

    /** What the address bar says; a suggestion for the form, saved only with the owner's account. */
    public function detectSiteUrl(): string
    {
        $forwardedProto = strtolower($this->firstHeaderValue($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $forwardedSsl = strtolower($this->firstHeaderValue($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''));
        $isHttps =
            isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'
            || $forwardedProto === 'https'
            || $forwardedSsl === 'on';

        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $this->sanitizeHost($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '' ?: $_SERVER['HTTP_HOST'] ?? 'localhost');

        return $protocol . $host;
    }

    /** The owner's own zone is asked on the «you» step; until then the server's stands. */
    protected function detectTimezone(): string
    {
        return date_default_timezone_get();
    }

    protected function saveSettings(string $appKey, string $timezone): void
    {
        config()->set('app.key', $appKey);
        config()->set('app.timezone', $timezone);

        $preferredLanguage = translation()->getPreferredLanguage();

        if (!empty($preferredLanguage)) {
            config()->set('lang.locale', $preferredLanguage);
        }

        config()->save();
    }

    protected function firstHeaderValue(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }

        return trim(explode(',', $value)[0]);
    }

    protected function sanitizeHost(mixed $host): string
    {
        $host = $this->firstHeaderValue($host);
        $host = preg_replace('/[\x00-\x1F\x7F]/', '', $host) ?? '';
        $host = trim($host);

        if (str_contains($host, '://')) {
            $parts = parse_url($host);
            $parsedHost = is_array($parts) && isset($parts['host']) ? (string) $parts['host'] : '';
            $parsedPort = is_array($parts) && isset($parts['port']) ? ':' . (int) $parts['port'] : '';
            $host = $parsedHost . $parsedPort;
        }

        $host = preg_split('/[\/?#]/', $host, 2)[0] ?? '';

        if ($host === '' || preg_match('/^(\[[0-9a-fA-F:.]+\]|[A-Za-z0-9.-]+)(:\d{1,5})?$/', $host) !== 1) {
            return 'localhost';
        }

        $colon = strrpos($host, ':');
        if ($colon !== false) {
            $port = substr($host, $colon + 1);
            if ($port !== '' && ctype_digit($port) && (int) $port > 65535) {
                return 'localhost';
            }
        }

        return $host;
    }
}
