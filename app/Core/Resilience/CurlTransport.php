<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Guzzle's cURL handler with the proxy decided per request by {@see PublicHost::proxyFor()}.
 */
final class CurlTransport
{
    private readonly CurlHandler $curl;

    public function __construct()
    {
        $this->curl = new CurlHandler();
    }

    /** @param array<string, mixed> $options */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $uri = $request->getUri();
        $host = PublicHost::ascii($uri->getHost());

        if ($host !== $uri->getHost()) {
            // The caller pinned and checked the name as written; cURL needs the ASCII form in the URL, Host and pin.
            $request = $request->withUri($uri->withHost($host));
            $curl = is_array($options['curl'] ?? null) ? $options['curl'] : [];
            if (is_array($curl[\CURLOPT_RESOLVE] ?? null)) {
                $curl[\CURLOPT_RESOLVE] = array_map(
                    static fn(mixed $entry): mixed => is_string($entry)
                        ? preg_replace_callback(
                            '/^[+-]?\K[^:]+/',
                            static fn(array $m): string => PublicHost::ascii($m[0]),
                            $entry,
                        )
                        : $entry,
                    $curl[\CURLOPT_RESOLVE],
                );
                $options['curl'] = $curl;
            }
        }

        $proxy = PublicHost::proxyFor($request->getUri(), $options['proxy'] ?? null);

        return ( $this->curl )($request, ['proxy' => $proxy] + $options);
    }
}
