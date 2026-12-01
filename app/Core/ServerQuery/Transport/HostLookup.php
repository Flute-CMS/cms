<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Transport;

use Closure;
use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Resilience\PublicHost;
use Throwable;

/**
 * Host names through the system resolver (hosts file, search domains, container DNS), remembered so a page does
 * not wait on the same lookup on every cold query. A lookup blocks for as long as the system resolver retries.
 */
final class HostLookup
{
    private const FOUND = 300;

    private const MISSED = 60;

    /** @var Closure(string): ?list<string> */
    private readonly Closure $resolve;

    /** @param ?Closure(string): ?list<string> $resolve addresses of a name, [] when it does not exist, null when it cannot be looked up here */
    public function __construct(
        private readonly ?AbstractCacheDriver $cache = null,
        ?Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? self::system(...);
    }

    /** The host as a socket or URL address takes it: an IPv6 literal in brackets. */
    public static function bracket(string $host): string
    {
        return str_contains($host, ':') && !str_starts_with($host, '[') ? "[{$host}]" : $host;
    }

    /** @return ?string the first address, IPv4 first; the name itself when it cannot be looked up here; null when it does not exist */
    public function address(string $host): ?string
    {
        $host = PublicHost::ascii(trim($host, '[] '));
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        if ($host === '') {
            return null;
        }

        $resolve = $this->resolve;

        /** @var ?string */
        return $this->remember('a.' . strtolower($host), static function () use ($host, $resolve): ?string {
            $addresses = $resolve($host);
            if ($addresses === null) {
                // Not knowing is not "no such name": the socket resolves the name itself, as without this lookup.
                return $host;
            }

            $v4 = array_filter(
                $addresses,
                static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            );

            return $v4[array_key_first($v4)] ?? $addresses[0] ?? null;
        });
    }

    /** @return ?array{0: string, 1: int} target and port of the first SRV record */
    public function srv(string $name): ?array
    {
        $name = implode('.', array_map(PublicHost::ascii(...), explode('.', $name)));

        /** @var ?array{0: string, 1: int} */
        return $this->remember('srv.' . strtolower($name), static function () use ($name): ?array {
            // The record is optional: without a DNS function the host and port are used as entered.
            $records = function_exists('dns_get_record') ? @dns_get_record($name, DNS_SRV) : false;
            $record = is_array($records) ? $records[0] ?? null : null;

            return (
                is_array($record) && is_string($record['target'] ?? null) && $record['target'] !== ''
                    ? [$record['target'], (int) ( $record['port'] ?? 0 )]
                    : null
            );
        });
    }

    /**
     * Both families the way the system resolves them (hosts file, NSS, DNS). Without the sockets extension only
     * IPv4 can be asked, so a name it does not know may still be an IPv6 one.
     *
     * @return ?list<string>
     */
    private static function system(string $host): ?array
    {
        if (function_exists('socket_addrinfo_lookup') && function_exists('socket_addrinfo_explain')) {
            $infos = @socket_addrinfo_lookup($host, null, ['ai_socktype' => SOCK_STREAM]);
            $addresses = [];
            foreach (is_array($infos) ? $infos : [] as $info) {
                $addr = socket_addrinfo_explain($info)['ai_addr'] ?? [];
                $ip = $addr['sin_addr'] ?? $addr['sin6_addr'] ?? null;
                if (is_string($ip)) {
                    $addresses[] = $ip;
                }
            }

            return $addresses;
        }

        $v4 = function_exists('gethostbynamel') ? gethostbynamel($host) : false;

        return is_array($v4) && $v4 !== [] ? $v4 : null;
    }

    private function remember(string $key, callable $resolve): mixed
    {
        $key = 'server_query.host.' . md5($key);
        $cache = $this->cache();
        $entry = $cache?->get($key); // @mago-expect analysis:mixed-assignment — cache is untyped
        if (is_array($entry) && array_key_exists('v', $entry)) {
            return $entry['v'];
        }

        $value = $resolve(); // @mago-expect analysis:mixed-assignment
        $cache?->set($key, ['v' => $value], $value === null ? self::MISSED : self::FOUND);

        return $value;
    }

    private function cache(): ?AbstractCacheDriver
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        try {
            /** @var AbstractCacheDriver */
            return cache();
        } catch (Throwable) {
            return null;
        }
    }
}
