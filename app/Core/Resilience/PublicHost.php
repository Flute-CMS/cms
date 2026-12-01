<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use GuzzleHttp\Handler\ProxyEnvironment;

/**
 * SSRF guard for user-supplied outbound URLs: resolves a host (A + AAAA) and
 * accepts it only when every address is publicly routable. Non-canonical IPv4
 * spellings (`127.1`, `0x7f.1`) are normalised by the resolver; IPv4-mapped /
 * -compatible / NAT64 / SIIT / 6to4 IPv6 forms are unwrapped and checked as IPv4.
 */
final class PublicHost
{
    private const SPECIAL = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/127',
        '64:ff9b:1::/48',
        '100::/64',
        '2001::/23',
        '2001:db8::/32',
        '3fff::/20',
        '5f00::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    /**
     * @return list<string>|null the resolved addresses, or null when the host does
     *                           not resolve or any address is non-public
     */
    public static function resolve(string $host): ?array
    {
        $host = strtolower(trim(self::ascii(trim($host)), "[] \t\n\r\0\x0B."));

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return null;
        }

        $ips = self::addresses($host);

        if ($ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return null;
            }
        }

        return $ips;
    }

    /** @return list<string> every A and AAAA address of the host, unfiltered; an IP literal (bracketed or not) is itself */
    public static function addresses(string $host): array
    {
        $host = strtolower(trim(self::ascii(trim($host)), "[] \t\n\r\0\x0B."));

        if ($host === '') {
            return [];
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * An internationalised name in its ASCII (punycode) form, the one every lookup, cURL pin and request must share;
     * unchanged when it is ASCII already, when the intl extension is missing or when it does not convert.
     */
    public static function ascii(string $host): string
    {
        if (!function_exists('idn_to_ascii') || preg_match('/[\x80-\xFF]/', $host) !== 1) {
            return $host;
        }

        $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES, INTL_IDNA_VARIANT_UTS46);

        return is_string($ascii) && $ascii !== '' ? $ascii : $host;
    }

    /** The URL with its host in the form {@see ascii()} gives; unchanged when there is nothing to convert. */
    public static function asciiUrl(string $url): string
    {
        try {
            $uri = new \GuzzleHttp\Psr7\Uri($url);
        } catch (\InvalidArgumentException) {
            return $url;
        }

        $host = self::ascii($uri->getHost());

        return $host === $uri->getHost() ? $url : (string) $uri->withHost($host);
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            $prefix = substr($packed, 0, 12);

            if (
                $prefix === str_repeat("\0", 10) . "\xff\xff"
                || $prefix === str_repeat("\0", 12)
                || $prefix === "\x00\x64\xff\x9b" . str_repeat("\0", 8)
                || $prefix === str_repeat("\0", 8) . "\xff\xff\0\0"
            ) {
                $packed = substr($packed, 12);
            } elseif (str_starts_with($packed, "\x20\x02")) {
                $packed = substr($packed, 2, 4);
            }
        }

        if (
            filter_var(
                (string) inet_ntop($packed),
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) === false
        ) {
            return false;
        }

        foreach (self::SPECIAL as $range) {
            [$network, $bits] = explode('/', $range);
            $network = (string) inet_pton($network);

            if (strlen($network) === strlen($packed) && self::within($packed, $network, (int) $bits)) {
                return false;
            }
        }

        return true;
    }

    private static function within(string $packed, string $network, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        $rest = $bits % 8;

        if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }

        $mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

        return $rest === 0 || ( ord($packed[$bytes]) & $mask ) === ( ord($network[$bytes]) & $mask );
    }

    /**
     * The handler for a request pinned to a checked address with CURLOPT_RESOLVE: cURL, or one that refuses every
     * request, because Guzzle's stream handler would look the name up again and ignore the pin. A request goes
     * through the proxy proxyFor() names, where the pin cannot apply; with none it goes straight to the pinned
     * address and never through a proxy.
     *
     * @param null|\Closure(): string $refusal the message of the refusal
     */
    public static function transport(?\Closure $refusal = null): callable
    {
        if (function_exists('curl_init')) {
            return new CurlTransport();
        }

        return static function () use ($refusal): never {
            throw new \RuntimeException(
                $refusal !== null ? $refusal() : 'The cURL extension is required to call a checked address.',
            );
        };
    }

    /**
     * The proxy a request goes through, '' for none, chosen exactly as Guzzle's cURL handler chooses it (the same
     * Guzzle helpers): the request's `proxy` option (a URL, or a per-scheme array with `no` as a list or a
     * comma-separated string, entries may carry a port), else the process environment as libcurl reads it:
     * `<scheme>_proxy`, `HTTPS_PROXY` (never `HTTP_PROXY`), `all_proxy` / `ALL_PROXY`, minus `no_proxy` / `NO_PROXY`.
     */
    public static function proxyFor(\Psr\Http\Message\UriInterface $uri, mixed $proxy): string
    {
        $scheme = $uri->getScheme();

        if ($proxy !== null && !is_array($proxy)) {
            return is_scalar($proxy) ? (string) $proxy : '';
        }

        if (is_array($proxy) && isset($proxy[$scheme])) {
            return (
                isset($proxy['no']) && \GuzzleHttp\Utils::isUriInNoProxy($uri, $proxy['no'])
                    ? ''
                    : ( is_scalar($proxy[$scheme]) ? (string) $proxy[$scheme] : '' )
            );
        }

        $found = ProxyEnvironment::getProxyForScheme($scheme);
        $no = ProxyEnvironment::getNoProxy();

        return $found === null
        || $no !== null && \GuzzleHttp\Utils::isUriInNoProxy($uri, ProxyEnvironment::splitNoProxy($no))
            ? ''
            : $found;
    }
}
