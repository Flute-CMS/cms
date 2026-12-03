<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use InvalidArgumentException;

// Only the site's own host or loopback, no redirects, a short timeout: the first silent request ends the check.
final class DeliveryProbe
{
    private const TIMEOUT = 3;

    private const ACCEPT = 'br, zstd, gzip';

    private const LOOPBACK = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function __construct(
        private readonly string $siteUrl,
        private readonly string $token,
    ) {
    }

    /**
     * @return array<string, mixed> `page` (status, server_encoding, server_encodings, cache_control, etag, revalidated),
     *                              `final_encoding`, `double`, `asset` (url, status, encoding, cache_control, server) or `error`
     */
    public function run(?string $baseUrl = null): array
    {
        $base = rtrim($baseUrl ?? $this->siteUrl, '/');
        $this->assertOwnHost($base);

        if (!function_exists('curl_init')) {
            return ['error' => 'no_curl'];
        }

        // PHP's own compression is off for these: what comes back encoded was encoded by the server.
        $plain = $this->get($base . '/', [
            'Accept-Encoding: identity',
            DeliveryPolicy::PROBE_HEADER . ': ' . $this->token,
        ]);
        if ($plain === null) {
            return ['error' => 'unreachable'];
        }

        $facts = [
            'page' => [
                'status' => $plain['status'],
                'server_encoding' => null,
                'server_encodings' => [],
                'cache_control' => $plain['headers']['cache-control'] ?? null,
                'etag' => isset($plain['headers']['etag']),
                'revalidated' => null,
            ],
            'final_encoding' => null,
            'double' => null,
            'asset' => null,
        ];

        if ($plain['status'] !== 200) {
            return $facts;
        }

        $encoded = $this->get($base . '/', [
            'Accept-Encoding: ' . self::ACCEPT,
            DeliveryPolicy::PROBE_HEADER . ': ' . $this->token,
        ]);
        if ($encoded === null) {
            return $facts;
        }
        $facts['page']['server_encoding'] = self::encodingOf($encoded['headers']);
        $facts['page']['server_encodings'] = array_values(array_filter([$facts['page']['server_encoding']]));

        if ($facts['page']['server_encoding'] !== null && $facts['page']['server_encoding'] !== 'gzip') {
            $gzip = $this->get($base . '/', [
                'Accept-Encoding: gzip',
                DeliveryPolicy::PROBE_HEADER . ': ' . $this->token,
            ]);
            if ($gzip !== null && self::encodingOf($gzip['headers']) === 'gzip') {
                $facts['page']['server_encodings'][] = 'gzip';
            }
        }

        $final = $this->get($base . '/', ['Accept-Encoding: ' . self::ACCEPT]);
        if ($final === null) {
            return $facts;
        }
        $facts['final_encoding'] = self::encodingOf($final['headers']);
        $facts['double'] = self::isDoubleEncoded($facts['final_encoding'], $final['body']);

        if ($facts['page']['etag']) {
            $again = $this->get($base . '/', [
                'Accept-Encoding: identity',
                'If-None-Match: ' . $plain['headers']['etag'],
                DeliveryPolicy::PROBE_HEADER . ': ' . $this->token,
            ]);
            $facts['page']['revalidated'] = $again === null ? null : $again['status'] === 304;
        }

        $asset = self::stylesheetOf($plain['body'], $base);
        if ($asset !== null) {
            $response = $this->get($asset, ['Accept-Encoding: ' . self::ACCEPT]);
            $facts['asset'] = $response === null
                ? null
                : [
                    'url' => $asset,
                    'status' => $response['status'],
                    'encoding' => self::encodingOf($response['headers']),
                    'cache_control' => $response['headers']['cache-control'] ?? null,
                    'server' => $response['headers']['server'] ?? null,
                ];
        }

        return $facts;
    }

    /**
     * @return null|array{path: string, status: int, type: null|string, cache_control: null|string, server: null|string}
     */
    public function image(string $path, ?string $baseUrl = null): ?array
    {
        $base = rtrim($baseUrl ?? $this->siteUrl, '/');

        return $this->picture(
            $path,
            $base . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/')))),
            true,
        );
    }

    /**
     * @return null|array{path: string, status: int, type: null|string, cache_control: null|string, server: null|string}
     */
    public function storedImage(string $path, string $url): ?array
    {
        return $this->picture($path, $url, false);
    }

    /**
     * @return null|array{path: string, status: int, type: null|string, cache_control: null|string, server: null|string}
     */
    private function picture(string $path, string $url, bool $own): ?array
    {
        $response = function_exists('curl_init') ? $this->get($url, ['Accept: image/avif,image/webp,*/*'], $own) : null;

        return (
            $response === null
                ? null
                : [
                    'path' => $path,
                    'status' => $response['status'],
                    'type' => isset($response['headers']['content-type'])
                        ? strtolower(trim(explode(';', $response['headers']['content-type'])[0]))
                        : null,
                    'cache_control' => $response['headers']['cache-control'] ?? null,
                    'server' => $response['headers']['server'] ?? null,
                ]
        );
    }

    public function assertOwnHost(string $url): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $own = strtolower((string) parse_url($this->siteUrl, PHP_URL_HOST));

        if (
            !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $host !== $own && !in_array($host, self::LOOPBACK, true)
        ) {
            throw new InvalidArgumentException('The delivery check only asks the site itself.');
        }
    }

    public static function stylesheetOf(string $html, string $base): ?string
    {
        if (preg_match_all('~<link\b[^>]*rel=["\']?stylesheet[^>]*>~i', $html, $tags) < 1) {
            return null;
        }

        foreach ($tags[0] as $tag) {
            // A file under assets/ is served by the web server; a stylesheet a PHP route renders would say nothing about it.
            if (preg_match('~href=["\']([^"\']*/assets/[^"\']+\?v=[^"\']+)["\']~i', $tag, $m) !== 1) {
                continue;
            }

            $href = html_entity_decode($m[1]);
            if (str_starts_with($href, '/') && !str_starts_with($href, '//')) {
                return $base . $href;
            }
            if (str_starts_with($href, $base . '/')) {
                return $href;
            }
        }

        return null;
    }

    /** @param array<string, string> $headers */
    private static function encodingOf(array $headers): ?string
    {
        $encoding = strtolower(trim($headers['content-encoding'] ?? ''));

        return $encoding === '' || $encoding === 'identity' ? null : $encoding;
    }

    // Still compressed after one decode = two layers; unknown for br/zstd without the extension.
    public static function isDoubleEncoded(?string $encoding, string $body): ?bool
    {
        $once = match ($encoding) {
            null => $body,
            'gzip' => @gzdecode($body),
            'deflate' => @gzinflate($body),
            'br' => function_exists('brotli_uncompress') ? @brotli_uncompress($body) : null,
            'zstd' => function_exists('zstd_uncompress') ? @zstd_uncompress($body) : null,
            default => null,
        };

        if ($once === null) {
            return null;
        }

        return $once === false || str_starts_with($once, "\x1f\x8b") || !str_contains(substr($once, 0, 512), '<');
    }

    /**
     * @param  list<string>                                                          $headers
     * @return null|array{status: int, headers: array<string, string>, body: string}
     */
    private function get(string $url, array $headers, bool $own = true): ?array
    {
        if ($own) {
            $this->assertOwnHost($url);
        } elseif (!in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            throw new InvalidArgumentException('A stored file is read over HTTP only.');
        }
        $loopback = in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::LOOPBACK, true);

        $received = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_HTTPHEADER => array_merge(
                preg_grep('~^accept:~i', $headers) === [] ? ['Accept: text/html,*/*'] : [],
                ['User-Agent: Flute delivery check'],
                $headers,
            ),
            // A self-signed certificate on the machine itself still says what the server sends.
            CURLOPT_SSL_VERIFYPEER => !$loopback,
            CURLOPT_SSL_VERIFYHOST => $loopback ? 0 : 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$received): int {
                // A 103 or 100 comes first: only the final answer's headers are kept.
                if (preg_match('~^HTTP/~i', $line) === 1) {
                    $received = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);

        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if (!is_string($body) || $status === 0) {
            return null;
        }

        return ['status' => $status, 'headers' => $received, 'body' => $body];
    }
}
