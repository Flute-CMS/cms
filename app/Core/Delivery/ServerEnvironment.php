<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

final class ServerEnvironment
{
    public const FRANKENPHP = 'frankenphp';

    public const NGINX = 'nginx';

    public const APACHE = 'apache';

    public const LITESPEED = 'litespeed';

    public const CADDY = 'caddy';

    public const BUILTIN = 'builtin';

    public const UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $server,
        public readonly string $sapi,
        public readonly bool $worker,
        public readonly string $protocol,
        public readonly ?string $cdn,
        public readonly bool $proxied,
        public readonly bool $secure,
    ) {
    }

    /** @param array<string, mixed> $server */
    public static function detect(array $server, string $sapi = PHP_SAPI, ?bool $worker = null): self
    {
        $cdn = match (true) {
            isset($server['HTTP_CF_RAY']) => 'cloudflare',
            isset($server['HTTP_X_AMZ_CF_ID']) || isset($server['HTTP_CLOUDFRONT_VIEWER_COUNTRY']) => 'cloudfront',
            isset($server['HTTP_FASTLY_CLIENT_IP']) || isset($server['HTTP_X_FASTLY_REQUEST_ID']) => 'fastly',
            default => null,
        };

        $proxied =
            $cdn !== null
            || isset($server['HTTP_X_FORWARDED_FOR'])
            || isset($server['HTTP_X_FORWARDED_PROTO'])
            || isset($server['HTTP_FORWARDED'])
            || isset($server['HTTP_VIA']);

        $secure =
            strtolower((string) ( $server['HTTPS'] ?? '' )) === 'on'
            || ( $server['HTTPS'] ?? '' ) === '1'
            || strtolower((string) ( $server['HTTP_X_FORWARDED_PROTO'] ?? '' )) === 'https';

        return new self(
            self::serverOf($sapi, strtolower((string) ( $server['SERVER_SOFTWARE'] ?? '' ))),
            $sapi,
            $worker ?? defined('FLUTE_WORKER') && FLUTE_WORKER === true,
            self::protocolOf((string) ( $server['SERVER_PROTOCOL'] ?? '' )),
            $cdn,
            $proxied,
            $secure,
        );
    }

    /** A browser only takes 103 over HTTP/2 or 3; a CDN talks to it in those whatever reaches PHP. */
    public function reachesBrowserOverHttp2(): bool
    {
        return $this->cdn !== null || version_compare($this->protocol, '2', '>=');
    }

    private static function serverOf(string $sapi, string $software): string
    {
        return match (true) {
            $sapi === 'frankenphp' || str_contains($software, 'frankenphp') => self::FRANKENPHP,
            $sapi === 'cli-server' => self::BUILTIN,
            $sapi === 'litespeed' || str_contains($software, 'litespeed') => self::LITESPEED,
            $sapi === 'apache2handler' || str_contains($software, 'apache') => self::APACHE,
            str_contains($software, 'nginx') || str_contains($software, 'openresty') => self::NGINX,
            str_contains($software, 'caddy') => self::CADDY,
            default => self::UNKNOWN,
        };
    }

    private static function protocolOf(string $protocol): string
    {
        if (preg_match('~^HTTP/(\d)(?:\.(\d))?~i', $protocol, $m) !== 1) {
            return '1.1';
        }

        return (int) $m[1] >= 2 ? $m[1] : $m[1] . '.' . ( $m[2] ?? '0' );
    }
}
