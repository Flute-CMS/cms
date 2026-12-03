<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Transport;

use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;

/**
 * The host is always the address the admin saved: callers build the URL from it, redirects are never
 * followed and only http/https is spoken, so an answer cannot steer a request elsewhere.
 */
final class HttpJson
{
    /** The queried server is untrusted; its JSON is a few KB, so cap the body. */
    public const MAX_BYTES = 524288;

    /**
     * @param array<string, string> $headers
     * @param ?array<string, mixed> $body JSON body; null = GET
     * @param bool $insecure skip TLS verification (servers that ship a self-signed certificate)
     * @return array<array-key, mixed>
     * @throws QueryFailure
     */
    public static function request(
        string $url,
        float $timeout,
        array $headers = [],
        ?array $body = null,
        bool $insecure = false,
    ): array {
        $headers = ['Accept' => 'application/json'] + $headers;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        [$status, $raw] = function_exists('curl_init')
            ? self::curl($url, $timeout, $headers, $body, $insecure)
            : self::stream($url, $timeout, $headers, $body, $insecure);

        if ($status === 401 || $status === 403) {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING, "HTTP {$status}");
        }

        if ($status >= 400) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL, "HTTP {$status}");
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL, 'not JSON');
        }

        return $data;
    }

    /**
     * @param array<string, string> $headers
     * @param ?array<string, mixed> $body
     * @return array{0: int, 1: string}
     */
    private static function curl(string $url, float $timeout, array $headers, ?array $body, bool $insecure): array
    {
        $ch = curl_init($url);
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => (int) ( $timeout * 1000 ),
            CURLOPT_TIMEOUT_MS => (int) ( $timeout * 1000 ),
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => !$insecure,
            CURLOPT_SSL_VERIFYHOST => $insecure ? 0 : 2,
            // MAXFILESIZE catches an honest Content-Length; the progress abort
            // catches chunked / lying / slow-drip bodies mid-transfer.
            CURLOPT_MAXFILESIZE => self::MAX_BYTES,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn($ch, $dlTotal, $dlNow): int => $dlNow > self::MAX_BYTES ? 1 : 0,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $errno !== 0) {
            throw new QueryFailure(
                $errno === CURLE_OPERATION_TIMEDOUT ? QueryResult::ERROR_NO_ANSWER : QueryResult::ERROR_CLOSED,
                'curl error ' . $errno,
            );
        }

        return [$status, (string) $raw];
    }

    /**
     * @param array<string, string> $headers
     * @param ?array<string, mixed> $body
     * @return array{0: int, 1: string}
     */
    private static function stream(string $url, float $timeout, array $headers, ?array $body, bool $insecure): array
    {
        $lines = '';
        foreach ($headers as $name => $value) {
            $lines .= $name . ': ' . $value . "\r\n";
        }

        $context = stream_context_create([
            'http' => [
                'method' => $body === null ? 'GET' : 'POST',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
                'header' => $lines,
                'content' => $body === null ? '' : (string) json_encode($body),
            ],
            'ssl' => ['verify_peer' => !$insecure, 'verify_peer_name' => !$insecure],
        ]);

        // Headers come from the stream: $http_response_header is deprecated as of PHP 8.5.
        $stream = @fopen($url, 'rb', false, $context);
        $raw = $stream === false ? false : self::readWithin($stream, $timeout);
        $headers = $stream === false ? [] : (array) ( stream_get_meta_data($stream)['wrapper_data'] ?? [] );
        if ($stream !== false) {
            fclose($stream);
        }
        if ($raw === false) {
            throw new QueryFailure(QueryResult::ERROR_NO_ANSWER);
        }

        $status = 0;
        foreach ($headers as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            }
        }

        return [$status, $raw];
    }

    /**
     * The context timeout bounds each read only: a body trickling in must not hold the worker past one deadline.
     *
     * @param resource $stream
     */
    private static function readWithin($stream, float $timeout): string|false
    {
        $deadline = microtime(true) + max(0.1, $timeout);
        $raw = '';
        while (!feof($stream) && strlen($raw) < self::MAX_BYTES) {
            $left = $deadline - microtime(true);
            if ($left <= 0) {
                return false;
            }
            @stream_set_timeout($stream, (int) $left, (int) ( fmod($left, 1) * 1_000_000 ));
            $chunk = fread($stream, min(8192, self::MAX_BYTES - strlen($raw)));
            if ($chunk === false) {
                return false;
            }
            $raw .= $chunk;
        }

        return $raw;
    }
}
