<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Flute\Core\Resilience\PublicHost;

/**
 * Downloads an image from a user-supplied URL into a temp file for the normal
 * upload path. SSRF-safe: http(s) only, no credentials, every resolved address
 * public, the connection pinned to those addresses (no DNS rebinding), no
 * redirects, size and time capped.
 */
final class RemoteImage
{
    private const TIMEOUT = 10;

    /** @return array{path: string, name: string} temp file + a name for extension checks */
    public static function fetch(string $url, int $maxBytes): array
    {
        $url = PublicHost::asciiUrl(trim($url));
        $parts = parse_url($url);

        if ($parts === false) {
            throw new MediaException('media.errors.url_invalid');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (
            !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || strlen($url) > 2048
        ) {
            throw new MediaException('media.errors.url_invalid');
        }

        $ips = PublicHost::resolve($host);

        if ($ips === null) {
            throw new MediaException('media.errors.url_blocked');
        }

        $port = (int) ( $parts['port'] ?? ( $scheme === 'https' ? 443 : 80 ) );
        $ip = str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0];
        $tmp = tempnam(sys_get_temp_dir(), 'flute-media-');
        $out = $tmp === false ? false : fopen($tmp, 'wb');

        if ($tmp === false || $out === false) {
            throw new MediaException('media.errors.storage');
        }

        $size = 0;
        $tooBig = false;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => [trim($host, '[]') . ':' . $port . ':' . $ip],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_USERAGENT => 'Flute-MediaLibrary/1.0',
            CURLOPT_FAILONERROR => true,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function ($c, int $total, int $now) use (&$tooBig, $maxBytes): int {
                $tooBig = $total > $maxBytes || $now > $maxBytes;

                return $tooBig ? 1 : 0;
            },
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use ($out, &$size, $maxBytes): int {
                $size += strlen($chunk);

                return $size > $maxBytes ? 0 : (int) fwrite($out, $chunk);
            },
        ]);

        $ok = curl_exec($curl) !== false;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        fclose($out);

        if (!$ok || $status !== 200 || $size === 0) {
            @unlink($tmp);

            throw match (true) {
                $tooBig || $size > $maxBytes => new MediaException('media.errors.too_large'),
                $status === 0 => new MediaException('media.errors.url_silent'),
                $status !== 200 => new MediaException('media.errors.url_status', params: ['status' => $status]),
                default => new MediaException('media.errors.url_not_image'),
            };
        }

        $base = basename((string) parse_url($url, PHP_URL_PATH));

        return ['path' => $tmp, 'name' => $base !== '' ? $base : 'image'];
    }
}
