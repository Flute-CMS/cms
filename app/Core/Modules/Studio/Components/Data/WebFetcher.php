<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Resilience\PublicHost;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

/**
 * Outbound GET for the Studio AI's web tools; a model-supplied URL is an SSRF surface, so every hop is checked.
 * http(s) only, no credentials, public hosts only, the connection pinned to the checked address (no DNS rebinding), size and time capped.
 * Config endpoints are the admin's own (may be localhost): no host check, and never redirected.
 */
final class WebFetcher
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const REDIRECTS = 3;

    private const CONNECT = 5;

    private const TOTAL = 15;

    private const AGENT = 'Mozilla/5.0 (compatible; FluteCMS-Studio/1.0; +https://flute-cms.com)';

    /**
     * @param (callable(string, ?string, int, int): array{status: int, type: string, location: string, body: string, cut: bool})|null $wire
     *        one hop without redirects: url, CURLOPT_RESOLVE pin, byte cap, seconds left
     */
    public function __construct(
        private readonly mixed $wire = null,
    ) {
    }

    public static function enabled(): bool
    {
        return filter_var(config('ai.web.enabled', true), FILTER_VALIDATE_BOOL);
    }

    /** A config value under ai.web; '' when the web tools are switched off. */
    public static function setting(string $key, string $default = ''): string
    {
        // @mago-expect analysis:mixed-assignment — config values are untyped
        $value = self::enabled() ? config('ai.web.' . $key, $default) : '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * A URL the model chose.
     *
     * @return array{url: string, status: int, type: string, charset: string, body: string, cut: bool} `url` is where it ended
     *         after redirects, `type` the bare lower-case media type, `cut` = the body hit the byte cap
     * @throws \RuntimeException with a reason the model can read
     */
    public function public(string $url, int $maxBytes = self::MAX_BYTES): array
    {
        $url = trim($url);
        $deadline = microtime(true) + self::TOTAL;

        for ($hop = 0; $hop <= self::REDIRECTS; $hop++) {
            $url = PublicHost::asciiUrl($url);
            $answer = $this->hop($url, self::pin($url), $maxBytes, $deadline);

            if ($answer['status'] < 300 || $answer['status'] >= 400 || $answer['location'] === '') {
                return ['url' => $url] + $answer;
            }

            try {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($answer['location']));
            } catch (\Throwable) {
                throw new \RuntimeException('the redirect target is not a valid URL');
            }
        }

        throw new \RuntimeException('too many redirects (more than ' . self::REDIRECTS . ')');
    }

    /**
     * Refuses a URL the model chose without fetching it (it is about to be handed to a third party).
     *
     * @throws \RuntimeException with a reason the model can read
     */
    public static function guard(string $url): void
    {
        self::pin(trim($url));
    }

    /**
     * An endpoint from config: no host check, no redirects.
     *
     * @return array{url: string, status: int, type: string, charset: string, body: string, cut: bool}
     */
    public function trusted(string $url, int $maxBytes = 1024 * 1024): array
    {
        if (!in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            throw new \RuntimeException('the configured endpoint is not an http(s) URL');
        }

        return ['url' => $url] + $this->hop($url, null, $maxBytes, microtime(true) + self::TOTAL);
    }

    private static function pin(string $url): string
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? $parts['host'] ?? '' : '';

        if (!is_array($parts) || !in_array($scheme, ['http', 'https'], true) || $host === '' || strlen($url) > 2048) {
            throw new \RuntimeException('only http(s) URLs with a host can be fetched');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('URLs with credentials are not fetched');
        }

        $ips = PublicHost::resolve($host);

        if ($ips === null) {
            throw new \RuntimeException(
                "{$host} does not resolve or is a private, local or link-local address — never fetched",
            );
        }

        $port = (int) ( $parts['port'] ?? ( $scheme === 'https' ? 443 : 80 ) );

        return trim($host, '[]') . ':' . $port . ':' . ( str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0] );
    }

    /** @return array{status: int, type: string, charset: string, location: string, body: string, cut: bool} */
    private function hop(string $url, ?string $pin, int $maxBytes, float $deadline): array
    {
        $left = (int) ceil($deadline - microtime(true));

        if ($left < 1) {
            throw new \RuntimeException('timed out after ' . self::TOTAL . ' s');
        }

        /** @var array{status: int, type: string, location: string, body: string, cut: bool} $answer */
        $answer = ( $this->wire ?? self::curl(...) )($url, $pin, $maxBytes, $left);
        $answer['charset'] = preg_match('/charset=["\']?([\w-]+)/i', $answer['type'], $m) === 1 ? $m[1] : '';
        $answer['type'] = strtolower(trim(explode(';', $answer['type'])[0]));

        return $answer;
    }

    /** @return array{status: int, type: string, location: string, body: string, cut: bool} */
    private static function curl(string $url, ?string $pin, int $maxBytes, int $timeout): array
    {
        $body = '';
        $cut = false;
        $headers = ['content-type' => '', 'location' => ''];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => $pin === null ? [] : [$pin],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => self::AGENT,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/json,image/*;q=0.9,*/*;q=0.5'],
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                if (preg_match('/^(content-type|location):\s*(.+)$/i', trim($line), $m) === 1) {
                    $headers[strtolower($m[1])] = trim($m[2]);
                }

                return strlen($line);
            },
            // The cap counts decoded bytes, so a compressed bomb stops here too.
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$body, &$cut, $maxBytes): int {
                $room = $maxBytes - strlen($body);

                if (strlen($chunk) > $room) {
                    $body .= substr($chunk, 0, $room);
                    $cut = true;

                    return 0;
                }

                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($curl) !== false;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        if (!$ok && !$cut) {
            throw new \RuntimeException('no answer' . ( $error !== '' ? ' (' . $error . ')' : '' ));
        }

        return [
            'status' => $status,
            'type' => $headers['content-type'],
            'location' => $headers['location'],
            'body' => $body,
            'cut' => $cut,
        ];
    }
}
