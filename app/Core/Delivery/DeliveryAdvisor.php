<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use Flute\Core\Support\Media\ImageVariants;

/**
 * @phpstan-type Finding array{key: string, severity: string, params: array<string, string>, fix: null|array{target: string, snippet: string}}
 */
final class DeliveryAdvisor
{
    public const OK = 'ok';

    public const NOTICE = 'notice';

    public const WARNING = 'warning';

    public const DANGER = 'danger';

    /**
     * @param  null|array<string, mixed>                                                      $facts DeliveryProbe::run() output
     * @param  array{zlib_output: bool, development: bool, hints: null|string, image_formats?: list<string>, variants_writable?: bool, state_writable?: bool, assets_writable?: bool} $php
     * @return list<Finding>
     */
    public static function advise(ServerEnvironment $env, ?array $facts, array $php): array
    {
        $edge = $env->cdn ?? ( $env->proxied ? 'proxy' : null );
        $out = [self::item($edge === null ? 'environment' : 'environment_edge', self::OK, [
            'server' => self::serverLabel($env),
            'protocol' => 'HTTP/' . $env->protocol,
            'edge' => (string) $edge,
        ])];

        if ($env->server === ServerEnvironment::BUILTIN && !$php['development']) {
            $out[] = self::item('builtin_server', self::WARNING);
        }

        if ($php['zlib_output']) {
            $out[] = self::item('zlib_output', self::WARNING, [], ConfigSnippets::php('zlib_output', $env->sapi));
        }

        $out = array_merge($out, self::checked($env, $facts, $php));
        $out[] = self::http2($env, self::target($env));
        $out[] = self::hints($env, $php['hints']);
        $out = array_merge($out, self::images($facts['image'] ?? null, $php, self::target($env)));
        $exposed = $facts['private_public'] ?? null;
        $out[] = is_array($exposed)
            ? self::item(
                'private_public',
                self::DANGER,
                ['folders' => (string) ( $exposed['folders'] ?? '' )],
                ['target' => 'bucket policy', 'snippet' => (string) ( $exposed['policy'] ?? '' )],
            )
            : null;
        $out[] = ( $php['state_writable'] ?? true ) === false
            ? self::item(
                'state_unwritable',
                self::WARNING,
                ['path' => 'storage/app'],
                ConfigSnippets::for('state_unwritable', 'shell'),
            )
            : null;
        $out[] = ( $php['assets_writable'] ?? true ) === false
            ? self::item(
                'assets_unwritable',
                self::WARNING,
                ['path' => 'public/assets'],
                ConfigSnippets::for('assets_unwritable', 'shell'),
            )
            : null;

        return array_values(array_filter($out));
    }

    /**
     * @param  null|array<string, mixed>                                       $facts
     * @param  array{zlib_output: bool, development: bool, hints: null|string} $php
     * @return list<null|Finding>
     */
    private static function checked(ServerEnvironment $env, ?array $facts, array $php): array
    {
        if ($facts === null) {
            return [self::item('unchecked', self::NOTICE)];
        }

        if (( $facts['error'] ?? null ) === 'running') {
            return [self::item('probe_running', self::NOTICE)];
        }

        if (isset($facts['error'])) {
            return [self::item('probe_failed', self::NOTICE, ['reason' => (string) $facts['error']])];
        }

        $page = (array) ( $facts['page'] ?? [] );
        if (( $page['status'] ?? 0 ) !== 200) {
            return [self::item('probe_status', self::NOTICE, ['status' => (string) ( $page['status'] ?? 0 )])];
        }

        $target = self::target($env);

        return [
            self::html($facts, $page, $target, $php['development']),
            ...self::asset($facts['asset'] ?? null, self::servedBy($facts['asset'] ?? null, $target)),
            self::revalidation($page, $env),
        ];
    }

    /**
     * @param  array<string, mixed> $facts
     * @param  array<string, mixed> $page
     * @return null|Finding
     */
    private static function html(array $facts, array $page, string $target, bool $development): ?array
    {
        if (( $facts['double'] ?? null ) === true) {
            return self::item('double_compression', self::DANGER);
        }

        if (is_string($page['server_encoding'] ?? null)) {
            return self::item('html_by_server', self::OK, ['encoding' => $page['server_encoding']]);
        }

        $final = $facts['final_encoding'] ?? null;
        if (!is_string($final)) {
            // A development install leaves full pages uncompressed on purpose (the profiler reads them).
            return (
                $development
                    ? null
                    : self::item(
                        'html_uncompressed',
                        self::WARNING,
                        [],
                        ConfigSnippets::for('html_uncompressed', $target),
                    )
            );
        }

        if (in_array($final, ['gzip', 'deflate'], true) && ConfigSnippets::for('html_brotli', $target) !== null) {
            return self::item(
                'html_brotli',
                self::NOTICE,
                ['encoding' => $final],
                ConfigSnippets::for('html_brotli', $target),
            );
        }

        return self::item('html_by_php', self::OK, ['encoding' => $final]);
    }

    /** @return list<Finding> */
    private static function asset(mixed $asset, string $target): array
    {
        if (!is_array($asset) || ( $asset['status'] ?? 0 ) !== 200) {
            return [];
        }

        $out = [];
        if (!str_contains((string) ( $asset['cache_control'] ?? '' ), 'immutable')) {
            $out[] = self::item(
                'asset_cache',
                self::WARNING,
                ['value' => (string) ( $asset['cache_control'] ?? '—' )],
                ConfigSnippets::for('asset_cache', $target),
            );
        }

        if (!is_string($asset['encoding'] ?? null)) {
            $out[] = self::item(
                'asset_uncompressed',
                self::WARNING,
                [],
                ConfigSnippets::for('asset_uncompressed', $target),
            );
        }

        if (
            $target === 'caddy'
            && ( $asset['br_copy'] ?? false ) === true
            && is_string($asset['encoding'] ?? null)
            && $asset['encoding'] !== 'br'
        ) {
            $out[] = self::item(
                'asset_precompressed',
                self::NOTICE,
                ['encoding' => $asset['encoding']],
                ConfigSnippets::for('asset_precompressed', $target),
            );
        }

        return $out !== [] ? $out : [self::item('asset_ok', self::OK, ['encoding' => (string) $asset['encoding']])];
    }

    /**
     * @param  array<string, mixed> $page
     * @return Finding
     */
    private static function revalidation(array $page, ServerEnvironment $env): array
    {
        $edge = ['edge' => $env->cdn ?? 'proxy'];

        return match (true) {
            !str_contains((string) ( $page['cache_control'] ?? '' ), 'no-cache') => self::item(
                'html_cache_header',
                self::WARNING,
                $edge + ['value' => (string) ( $page['cache_control'] ?? '—' )],
            ),
            ( $page['etag'] ?? false ) !== true => self::item('html_etag', self::WARNING, $edge),
            ( $page['revalidated'] ?? null ) === false => self::item('html_304', self::WARNING, $edge),
            default => self::item('html_revalidate', self::OK),
        };
    }

    /** @return null|Finding */
    private static function http2(ServerEnvironment $env, string $target): ?array
    {
        if ($env->reachesBrowserOverHttp2() || $env->proxied || $env->server === ServerEnvironment::BUILTIN) {
            return null;
        }

        return self::item('http2', self::NOTICE, [], ConfigSnippets::for('http2', $target));
    }

    /**
     * @param  array<string, mixed> $php
     * @return list<Finding>
     */
    private static function images(mixed $image, array $php, string $target): array
    {
        if (!array_key_exists('image_formats', $php)) {
            return [];
        }

        $formats = (array) $php['image_formats'];
        $out = [match (true) {
            $formats === [] => self::item('images_no_gd', self::WARNING),
            !in_array('avif', $formats, true) => self::item('images_no_avif', self::NOTICE),
            default => self::item('images_ok', self::OK, ['formats' => implode(', ', $formats)]),
        }];

        if (( $php['variants_writable'] ?? true ) === false) {
            $out[] = self::item(
                'variants_unwritable',
                self::WARNING,
                ['path' => 'public/' . ImageVariants::DIR],
                ConfigSnippets::for('variants_unwritable', 'shell'),
            );
        }

        if (is_array($image) && ( $image['status'] ?? 0 ) === 200) {
            $stored = ( $image['remote'] ?? false ) === true;
            $target = self::servedBy($image, $target);
            if (( $image['type'] ?? null ) !== 'image/avif') {
                $out[] = self::item(
                    'avif_type',
                    self::WARNING,
                    ['type' => (string) ( $image['type'] ?? '—' )],
                    $stored ? null : ConfigSnippets::for('avif_type', $target),
                );
            }
            if (
                !$stored
                && str_contains((string) $image['path'], ImageVariants::DIR)
                && !str_contains((string) ( $image['cache_control'] ?? '' ), 'immutable')
            ) {
                $out[] = self::item(
                    'variants_cache',
                    self::WARNING,
                    ['value' => (string) ( $image['cache_control'] ?? '—' )],
                    ConfigSnippets::for('variants_cache', $target),
                );
            }
        }

        return $out;
    }

    /** @return Finding */
    private static function hints(ServerEnvironment $env, ?string $mode): array
    {
        return match (true) {
            $mode === DeliveryPolicy::HINTS_SEND => self::item('hints_103', self::OK),
            $mode === DeliveryPolicy::HINTS_LINK && $env->cdn === 'cloudflare' => self::item(
                'hints_cloudflare',
                self::NOTICE,
            ),
            $mode === DeliveryPolicy::HINTS_LINK => self::item('hints_link', self::OK),
            $env->server === ServerEnvironment::FRANKENPHP => self::item('hints_need_http2', self::NOTICE),
            default => self::item('hints_unavailable', self::NOTICE),
        };
    }

    private static function servedBy(mixed $response, string $target): string
    {
        $software = is_array($response) ? (string) ( $response['server'] ?? '' ) : '';
        $front = $software === '' ? '' : self::target(ServerEnvironment::detect(['SERVER_SOFTWARE' => $software], ''));

        return $front !== '' ? $front : $target;
    }

    private static function target(ServerEnvironment $env): string
    {
        return match ($env->server) {
            ServerEnvironment::NGINX => 'nginx',
            ServerEnvironment::APACHE, ServerEnvironment::LITESPEED => 'apache',
            ServerEnvironment::CADDY, ServerEnvironment::FRANKENPHP => 'caddy',
            default => '',
        };
    }

    private static function serverLabel(ServerEnvironment $env): string
    {
        $name = match ($env->server) {
            ServerEnvironment::FRANKENPHP => $env->worker ? 'FrankenPHP (worker)' : 'FrankenPHP',
            ServerEnvironment::NGINX => 'nginx',
            ServerEnvironment::APACHE => 'Apache',
            ServerEnvironment::LITESPEED => 'LiteSpeed',
            ServerEnvironment::CADDY => 'Caddy',
            ServerEnvironment::BUILTIN => 'PHP built-in server',
            default => 'unknown server',
        };

        return match ($env->sapi) {
            'fpm-fcgi' => $name . ' + PHP-FPM',
            'apache2handler' => $name . ' + mod_php',
            'cgi-fcgi' => $name . ' + FastCGI',
            default => $name,
        };
    }

    /**
     * @param  array<string, string>                        $params
     * @param  null|array{target: string, snippet: string} $fix
     * @return Finding
     */
    private static function item(string $key, string $severity, array $params = [], ?array $fix = null): array
    {
        return ['key' => $key, 'severity' => $severity, 'params' => $params, 'fix' => $fix];
    }
}
