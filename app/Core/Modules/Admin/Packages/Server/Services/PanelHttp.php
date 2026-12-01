<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Closure;
use Flute\Core\Resilience\PublicHost;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/** The HTTP client of every game panel: the panel address is operator-supplied, so each request and redirect hop is host-checked and pinned to the checked addresses. */
final class PanelHttp
{
    /**
     * Built on cURL alone: Guzzle's stream fallback resolves the name again and ignores the pin.
     *
     * @param array<string, mixed> $config Guzzle options; a `handler` is wrapped, not replaced
     */
    public static function client(array $config = []): Client
    {
        $stack = HandlerStack::create(
            $config['handler'] ?? PublicHost::transport(
                static fn(): string => __('admin-server.import.errors.no_curl'),
            ),
        );
        // Pushed last, so it sits under the redirect middleware and sees every hop.
        $stack->push(static fn(callable $next): Closure => static function (
            RequestInterface $request,
            array $options,
        ) use ($next) {
            $uri = $request->getUri();
            $ips = self::assertHostAllowed($uri->getHost());

            // The transport must call the addresses just checked, not resolve the name again.
            if (defined('CURLOPT_RESOLVE') && filter_var(trim($uri->getHost(), '[]'), FILTER_VALIDATE_IP) === false) {
                $port = $uri->getPort() ?? ( $uri->getScheme() === 'https' ? 443 : 80 );
                $pin = implode(',', array_map(static fn(string $ip): string => str_contains($ip, ':')
                    ? "[{$ip}]"
                    : $ip, $ips));
                $options['curl'] =
                    [\CURLOPT_RESOLVE => ["{$uri->getHost()}:{$port}:{$pin}"]] + (array) ( $options['curl'] ?? [] );
            }

            return $next($request, $options);
        });

        return new Client(['handler' => $stack] + $config);
    }

    /**
     * Every A and AAAA address must be public, or loopback / LAN / CGNAT / ULA while server.panel_block_private_ranges is off.
     *
     * @return list<string> the checked addresses
     *
     * @throws RuntimeException
     */
    public static function assertHostAllowed(string $host): array
    {
        if (trim($host, "[] \t\n\r\0\x0B.") === '') {
            throw new RuntimeException(__('admin-server.import.errors.bad_url'));
        }

        $ips = PublicHost::addresses($host);

        if ($ips === []) {
            throw new RuntimeException(__('admin-server.import.errors.unreachable'));
        }

        $blockPrivate = function_exists('config') && (bool) config('server.panel_block_private_ranges', false);

        foreach ($ips as $ip) {
            if (!PublicHost::isPublicIp($ip) && ( $blockPrivate || !self::isLocal($ip) )) {
                throw new RuntimeException(__('admin-server.import.errors.bad_url'));
            }
        }

        return $ips;
    }

    private static function isLocal(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        $ip = (string) inet_ntop($packed);

        if (strlen($packed) === 16) {
            return $ip === '::1' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
        }

        $long = (int) ip2long($ip);

        return (
            ( $long >> 24 ) === 127
            || ( $long & 0xFFC0_0000 ) === 0x6440_0000
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false
        );
    }
}
