<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Resilience\PublicHost;
use GuzzleHttp\Client;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The only way a gateway driver talks to its API: HTTPS to a public host, the service's timeouts and breaker, no redirects, no retries.
 * Logs carry host, status and time only, never an address, header or body: any may hold a key.
 */
final class GatewayHttp
{
    private ?Client $client = null;

    /**
     * @param mixed $handler Guzzle handler for tests; with one, no host is resolved
     * @param string|null $caBundle the roots to verify the gateway against instead of the system set
     */
    public function __construct(
        private readonly string $service,
        private readonly ?OutboundHttp $factory = null,
        private readonly mixed $handler = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?string $caBundle = null,
    ) {
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, string> $headers
     *
     * @throws GatewayException
     */
    public function get(string $url, array $query = [], array $headers = []): HttpResult
    {
        return $this->send('GET', $url, ['query' => $query, 'headers' => $headers]);
    }

    /**
     * @param array<array-key, mixed> $json
     * @param array<string, string> $headers
     *
     * @throws GatewayException
     */
    public function postJson(string $url, array $json, array $headers = []): HttpResult
    {
        return $this->send('POST', $url, ['json' => $json, 'headers' => $headers]);
    }

    /**
     * The same guarantees as postJson(), for a gateway whose API takes PUT.
     *
     * @param array<array-key, mixed> $json
     * @param array<string, string> $headers
     *
     * @throws GatewayException
     */
    public function putJson(string $url, array $json, array $headers = []): HttpResult
    {
        return $this->send('PUT', $url, ['json' => $json, 'headers' => $headers]);
    }

    /**
     * The same guarantees as postJson(), for a gateway that cancels or refunds by DELETE.
     *
     * @param array<array-key, mixed> $json the body, when the API takes one
     * @param array<string, string> $headers
     *
     * @throws GatewayException
     */
    public function delete(string $url, array $json = [], array $headers = []): HttpResult
    {
        return $this->send('DELETE', $url, ( $json !== [] ? ['json' => $json] : [] ) + ['headers' => $headers]);
    }

    /**
     * @param array<array-key, mixed> $form nested arrays are sent as a[b][c]
     * @param array<string, string> $headers
     *
     * @throws GatewayException
     */
    public function postForm(string $url, array $form, array $headers = []): HttpResult
    {
        return $this->send('POST', $url, ['form_params' => $form, 'headers' => $headers]);
    }

    /** @return array<string, string> */
    public function basic(string $user, #[\SensitiveParameter] string $password): array
    {
        return ['Authorization' => 'Basic ' . base64_encode($user . ':' . $password)];
    }

    /** @return array<string, string> */
    public function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws GatewayException
     */
    private function send(string $method, string $url, array $options): HttpResult
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? (string) ( $parts['host'] ?? '' ) : '';

        if ($host === '' || strtolower((string) ( $parts['scheme'] ?? '' )) !== 'https') {
            $this->log('payments.http.refused', ['host' => $host, 'reason' => 'not_https']);

            throw new GatewayException(__('lk.pay.unavailable'));
        }

        if ($this->handler === null) {
            $addresses = PublicHost::resolve($host);

            if ($addresses === null) {
                $this->log('payments.http.refused', ['host' => $host, 'reason' => 'not_public']);

                throw new GatewayException(__('lk.pay.unavailable'));
            }

            // The address that was checked is the address that is called.
            if (defined('CURLOPT_RESOLVE') && filter_var($host, FILTER_VALIDATE_IP) === false) {
                $port = (int) ( $parts['port'] ?? 443 );
                $options['curl'] = [\CURLOPT_RESOLVE => ["{$host}:{$port}:{$addresses[0]}"]];
            }
        }

        $started = microtime(true);

        try {
            $response = $this->client()->request($method, $url, $options);
        } catch (Throwable $e) {
            // The exception message quotes the address and the answer: only its class is kept.
            $this->log('payments.http.failed', [
                'host' => $host,
                'error' => $e::class,
                'duration_ms' => self::since($started),
            ]);

            throw new GatewayException(__('lk.pay.unavailable'));
        }

        $result = new HttpResult($response->getStatusCode(), (string) $response->getBody());

        if (!$result->ok()) {
            $this->log('payments.http.status', [
                'host' => $host,
                'status' => $result->status,
                'duration_ms' => self::since($started),
            ]);
        }

        return $result;
    }

    private function client(): Client
    {
        return $this->client ??= ( $this->factory ?? OutboundHttp::global() )->make($this->service, [
            'http_errors' => false,
            // A redirect is how a public address hands the request to an internal one.
            'allow_redirects' => false,
        ]
        + ['handler' => $this->handler ?? PublicHost::transport()]
        + ( $this->caBundle !== null ? ['verify' => $this->caBundle] : [] ));
    }

    /** @param array<string, mixed> $context */
    private function log(string $message, array $context): void
    {
        $context = ['service' => $this->service] + $context;

        if ($this->logger !== null) {
            $this->logger->warning($message, $context);

            return;
        }

        try {
            logs()->warning($message, $context);
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // No logger must never turn a refusal into a crash.
        }
    }

    private static function since(float $started): int
    {
        return (int) round(( microtime(true) - $started ) * 1000);
    }
}
