<?php

declare(strict_types = 1);

/**
 * Vendor-free HTTP helpers for the bootstrap installer; must not depend on vendor/.
 */

if (!function_exists('flute_vendor_http_json')) {
    /**
     * @return non-empty-string
     */
    function flute_vendor_http_agent(): string
    {
        return 'Flute-CMS-Bootstrap';
    }

    /**
     * Downloads are limited to GitHub: a tampered API response must not point at another host.
     */
    function flute_vendor_url_allowed(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ( $parts['scheme'] ?? '' ) !== 'https') {
            return false;
        }

        $host = strtolower((string) ( $parts['host'] ?? '' ));

        return $host === 'github.com' || $host === 'api.github.com' || substr($host, -22) === '.githubusercontent.com';
    }

    function flute_vendor_http_body(string $url, int $timeout = 20): ?string
    {
        if (!flute_vendor_url_allowed($url)) {
            return null;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_USERAGENT => flute_vendor_http_agent(),
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            ]);

            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

            return is_string($body) && $status >= 200 && $status < 300 ? $body : null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'follow_location' => 1,
                'max_redirects' => 5,
                'header' => 'User-Agent: ' . flute_vendor_http_agent() . "\r\nAccept: application/vnd.github+json\r\n",
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $body = @file_get_contents($url, false, $context);

        return is_string($body) && $body !== '' ? $body : null;
    }

    function flute_vendor_http_json(string $url, int $timeout = 20): ?array
    {
        $body = flute_vendor_http_body($url, $timeout);
        if (!is_string($body)) {
            return null;
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Resumable: appends from byte $from. A server ignoring Range (200) restarts from zero, never double-appends.
     *
     * @return array{error: ?string, complete: bool}
     */
    function flute_vendor_http_download(string $url, string $target, int $from, float $deadline): array
    {
        if (!flute_vendor_url_allowed($url)) {
            return ['error' => 'Refused to download from a non-GitHub host.', 'complete' => false];
        }

        $seconds = (int) max(3, floor($deadline - microtime(true)));

        return function_exists('curl_init')
            ? flute_vendor_http_download_curl($url, $target, $from, $seconds)
            : flute_vendor_http_download_stream($url, $target, $from, $seconds);
    }

    /**
     * @return array{error: ?string, complete: bool}
     */
    function flute_vendor_http_download_curl(string $url, string $target, int $from, int $seconds): array
    {
        $handle = @fopen($target, $from > 0 ? 'r+b' : 'wb');
        if (!is_resource($handle)) {
            return ['error' => 'Cannot open ' . $target . ' for writing.', 'complete' => false];
        }

        if ($from > 0) {
            fseek($handle, $from);
        }

        $status = 0;
        $restarted = false;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => flute_vendor_http_agent(),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => $from > 0 ? ['Range: bytes=' . $from . '-'] : [],
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $ch, string $header) use (&$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                    $status = (int) $m[1];
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $ch, string $chunk) use (
                $handle,
                $from,
                &$status,
                &$restarted,
            ): int {
                if ($from > 0 && $status === 200 && !$restarted) {
                    // Range was ignored: drop what we had and take the full body.
                    ftruncate($handle, 0);
                    rewind($handle);
                    $restarted = true;
                }

                return fwrite($handle, $chunk) ?: 0;
            },
        ]);

        $ok = curl_exec($ch);
        $error = curl_errno($ch);
        $message = curl_error($ch);
        fclose($handle);

        if ($status >= 400) {
            return ['error' => 'HTTP ' . $status, 'complete' => false];
        }

        // A timeout is the expected way a slice ends; the next poll resumes it.
        if ($ok === false && $error !== CURLE_OPERATION_TIMEDOUT) {
            return ['error' => $message !== '' ? $message : 'cURL error ' . $error, 'complete' => false];
        }

        return ['error' => null, 'complete' => $ok !== false];
    }

    /**
     * @return array{error: ?string, complete: bool}
     */
    function flute_vendor_http_download_stream(string $url, string $target, int $from, int $seconds): array
    {
        $headers = 'User-Agent: ' . flute_vendor_http_agent() . "\r\n";
        if ($from > 0) {
            $headers .= 'Range: bytes=' . $from . "-\r\n";
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $seconds,
                'follow_location' => 1,
                'max_redirects' => 5,
                'header' => $headers,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $in = @fopen($url, 'rb', false, $context);
        if (!is_resource($in)) {
            return ['error' => 'Cannot open the download stream.', 'complete' => false];
        }

        $status = 0;
        foreach ((array) ( stream_get_meta_data($in)['wrapper_data'] ?? [] ) as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        if ($status >= 400) {
            fclose($in);

            return ['error' => 'HTTP ' . $status, 'complete' => false];
        }

        $append = $from > 0 && $status === 206;
        $out = @fopen($target, $append ? 'r+b' : 'wb');
        if (!is_resource($out)) {
            fclose($in);

            return ['error' => 'Cannot open ' . $target . ' for writing.', 'complete' => false];
        }

        if ($append) {
            fseek($out, $from);
        }

        $stop = microtime(true) + $seconds;
        while (!feof($in) && microtime(true) < $stop) {
            $chunk = fread($in, 262144);
            if ($chunk === false || $chunk === '') {
                break;
            }
            fwrite($out, $chunk);
        }

        $complete = feof($in);
        fclose($in);
        fclose($out);

        return ['error' => null, 'complete' => $complete];
    }
}
