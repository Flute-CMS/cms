<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

final class DeliveryPolicy
{
    public const PROBE_HEADER = 'X-Flute-Probe';

    public const HINTS_SEND = 'send';

    public const HINTS_LINK = 'link';

    // null: the server compresses it, zlib.output_compression would wrap it again, or the self-check is asking.
    public static function encoding(
        string $acceptEncoding,
        ?string $probe = null,
        ?string $mode = null,
        bool $html = true,
    ): ?string {
        if ($probe !== null && $probe !== '' && hash_equals(self::probeToken(), $probe)) {
            return null;
        }

        $mode ??= self::setting('delivery.compression', 'auto');

        if (
            $mode === 'off'
            || $mode === 'server'
            || filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)
        ) {
            return null;
        }

        $accepted = self::accepted($acceptEncoding);

        // Only HTML in the encodings the check saw: Chrome asks plain HTTP for gzip only; nginx skips JSON by default.
        if ($mode === 'auto' && $html && array_intersect_key(array_flip(self::serverEncodings()), $accepted) !== []) {
            return null;
        }

        return self::bestOf($accepted);
    }

    /** @return list<string> */
    public static function serverEncodings(): array
    {
        $encodings = DeliveryState::facts()['page']['server_encodings'] ?? [];

        return is_array($encodings) ? array_values(array_filter($encodings, 'is_string')) : [];
    }

    public static function best(string $acceptEncoding): ?string
    {
        return self::bestOf(self::accepted($acceptEncoding));
    }

    /** @return array<string, true> */
    private static function accepted(string $acceptEncoding): array
    {
        $accepted = [];
        foreach (explode(',', strtolower($acceptEncoding)) as $part) {
            $pieces = explode(';', trim($part));
            $q = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                if (preg_match('~^\s*q=([0-9.]+)~', $param, $m) === 1) {
                    $q = (float) $m[1];
                }
            }
            if ($pieces[0] !== '' && $q > 0) {
                $accepted[trim($pieces[0])] = true;
            }
        }

        return $accepted;
    }

    /** @param array<string, true> $accepted */
    private static function bestOf(array $accepted): ?string
    {
        $available = [
            'br' => function_exists('brotli_compress'),
            'zstd' => function_exists('zstd_compress'),
            'gzip' => function_exists('gzencode'),
            'deflate' => function_exists('gzdeflate'),
        ];

        foreach ($available as $encoding => $can) {
            if ($can && isset($accepted[$encoding])) {
                return $encoding;
            }
        }

        return null;
    }

    public static function compress(string $content, string $encoding): ?string
    {
        $out = match ($encoding) {
            'br' => function_exists('brotli_compress') ? brotli_compress($content, 5) : false,
            'zstd' => function_exists('zstd_compress') ? zstd_compress($content, 3) : false,
            'gzip' => gzencode($content, 6),
            'deflate' => gzdeflate($content, 6),
            default => false,
        };

        return is_string($out) && strlen($out) < strlen($content) ? $out : null;
    }

    // `send`: a 103 from FrankenPHP; `link`: a Link header a CDN turns into 103; null: nothing would read them.
    public static function earlyHints(ServerEnvironment $env, ?string $mode = null): ?string
    {
        $mode ??= self::setting('delivery.early_hints', 'auto');

        if ($mode === 'off') {
            return null;
        }

        if (function_exists('headers_send') && ( $mode === 'on' || $env->reachesBrowserOverHttp2() )) {
            return self::HINTS_SEND;
        }

        return $mode === 'on' || $env->cdn !== null ? self::HINTS_LINK : null;
    }

    public static function probeToken(): string
    {
        return hash_hmac('sha256', 'delivery-probe', self::setting('app.key', ''));
    }

    private static function setting(string $key, string $default): string
    {
        return function_exists('config') ? (string) config($key, $default) : $default;
    }
}
