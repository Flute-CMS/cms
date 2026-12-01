<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Gateway\GatewayHttp;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Log\AbstractLogger;

require_once __DIR__ . '/Fixtures/helpers.php';

final class GatewayHttpTest extends FluteTestCase
{
    private const SECRET = 'sk_live_do_not_log';

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $logged = [];

    public function test_a_non_2xx_answer_is_a_result_not_an_exception(): void
    {
        $mock = new MockHandler([new Response(402, [], '{"error":{"code":"card_declined","path":[{"a":7}]}}')]);

        $result = $this->http($mock)->postForm('https://api.gateway.test/v1/pay', ['a' => ['b' => 1]]);

        self::assertSame(402, $result->status);
        self::assertFalse($result->ok());
        self::assertSame('card_declined', $result->json('error.code'));
        self::assertSame(7, $result->json('error.path.0.a'));
        self::assertNull($result->json('error.missing'));
        self::assertSame('a%5Bb%5D=1', (string) $mock->getLastRequest()?->getBody());
        self::assertFalse($mock->getLastOptions()['allow_redirects']);
    }

    public function test_a_gateway_with_its_own_roots_is_verified_against_them_only_then(): void
    {
        $config = require self::projectPath('config/resilience.php');
        $mock = new MockHandler([new Response(200), new Response(200)]);

        ( new GatewayHttp(
            'payments.Demo',
            new OutboundHttp($config['http']),
            $mock,
            caBundle: '/tmp/ca-demo.pem',
        ) )->get('https://api.gateway.test/a');
        self::assertSame('/tmp/ca-demo.pem', $mock->getLastOptions()['verify']);

        $this->http($mock)->get('https://api.gateway.test/b');
        self::assertTrue($mock->getLastOptions()['verify'] ?? true, 'without its own roots the system set decides');
    }

    public function test_requests_carry_the_payments_budget_headers_and_body(): void
    {
        $mock = new MockHandler([new Response(200, [], 'plain'), new Response(200, [], '{"ok":true}')]);
        $http = $this->http($mock);

        $first = $http->get('https://api.gateway.test/status', ['id' => 'p1'], $http->bearer('t0ken'));

        self::assertTrue($first->ok());
        self::assertSame('plain', $first->body());
        self::assertSame([], $first->json());
        self::assertSame('id=p1', $mock->getLastRequest()?->getUri()->getQuery());
        self::assertSame('Bearer t0ken', $mock->getLastRequest()?->getHeaderLine('Authorization'));
        self::assertSame('payments.Demo', $mock->getLastRequest()?->getHeaderLine('X-Flute-Service'));
        self::assertSame(3.0, $mock->getLastOptions()['connect_timeout']);
        self::assertSame(10.0, $mock->getLastOptions()['timeout']);

        $http->postJson('https://api.gateway.test/pay', ['amount' => 100], $http->basic('shop', 'pw'));

        self::assertSame('{"amount":100}', (string) $mock->getLastRequest()?->getBody());
        self::assertSame('Basic ' . base64_encode('shop:pw'), $mock->getLastRequest()?->getHeaderLine('Authorization'));
    }

    public function test_put_sends_json_with_the_same_guards_as_post(): void
    {
        $mock = new MockHandler([new Response(200, [], '{"data":{"status":"success"}}')]);
        $http = $this->http($mock);

        $result = $http->putJson('https://api.gateway.test/verify', ['orderId' => 7], $http->basic('shop', 'pw'));

        self::assertSame('success', $result->json('data.status'));
        self::assertSame('PUT', $mock->getLastRequest()?->getMethod());
        self::assertSame('{"orderId":7}', (string) $mock->getLastRequest()?->getBody());
        self::assertSame('payments.Demo', $mock->getLastRequest()?->getHeaderLine('X-Flute-Service'));
        self::assertFalse($mock->getLastOptions()['allow_redirects']);
        self::assertSame(10.0, $mock->getLastOptions()['timeout']);

        $this->expectException(GatewayException::class);
        $http->putJson('http://api.gateway.test/verify', []);
    }

    public function test_delete_sends_an_optional_json_body_with_the_same_guards(): void
    {
        $mock = new MockHandler([new Response(200, [], '{"success":true}'), new Response(200, [], '{}')]);
        $http = $this->http($mock);

        self::assertTrue($http->delete('https://api.gateway.test/payment/7', [], $http->bearer('t'))->json('success'));
        self::assertSame('DELETE', $mock->getLastRequest()?->getMethod());
        self::assertSame('', (string) $mock->getLastRequest()?->getBody());
        self::assertSame('Bearer t', $mock->getLastRequest()?->getHeaderLine('Authorization'));
        self::assertFalse($mock->getLastOptions()['allow_redirects']);

        $http->delete('https://api.gateway.test/payment/7/partial', ['refund_amount' => 100]);
        self::assertSame('{"refund_amount":100}', (string) $mock->getLastRequest()?->getBody());

        $this->expectException(GatewayException::class);
        $http->delete('http://api.gateway.test/payment/7');
    }

    public function test_plain_http_is_refused_before_anything_is_sent(): void
    {
        $mock = new MockHandler([new Response(200)]);

        try {
            $this->http($mock)->get('http://api.gateway.test/status');
            self::fail('plain http must be refused');
        } catch (GatewayException) {
            self::assertCount(1, $mock, 'the queued answer was never taken');
        }
    }

    public function test_the_scheme_is_read_case_blind(): void
    {
        $mock = new MockHandler([new Response(200, [], 'ok')]);

        self::assertSame('ok', $this->http($mock)->get('HTTPS://api.gateway.test/status')->body());
    }

    public function test_refusals_and_failed_answers_are_logged_with_the_service_and_host(): void
    {
        $mock = new MockHandler([new Response(503)]);
        $http = $this->http($mock);

        try {
            $http->get('http://api.gateway.test/status');
            self::fail('plain http must be refused');
        } catch (GatewayException) {
            self::assertSame(
                [
                    'payments.http.refused',
                    ['service' => 'payments.Demo', 'host' => 'api.gateway.test', 'reason' => 'not_https'],
                ],
                $this->logged[0],
            );
        }

        $http->get('https://api.gateway.test/status');

        [$message, $context] = $this->logged[1];
        self::assertSame('payments.http.status', $message);
        self::assertSame(['service', 'host', 'status', 'duration_ms'], array_keys($context));
        self::assertSame('api.gateway.test', $context['host']);
        self::assertSame(503, $context['status']);
        self::assertGreaterThanOrEqual(0, $context['duration_ms']);
        self::assertLessThan(60_000, $context['duration_ms']);
    }

    public function test_internal_addresses_are_refused(): void
    {
        foreach ([
            'https://127.0.0.1/x',
            'https://localhost/x',
            'https://10.0.0.5/x',
            'https://[::1]/x',
            'https://169.254.169.254/latest',
        ] as $url) {
            try {
                ( new GatewayHttp('payments.Demo', new OutboundHttp(), null, $this->logger()) )->get($url);
                self::fail($url . ' must be refused');
            } catch (GatewayException) {
                self::assertSame(
                    [
                        'service' => 'payments.Demo',
                        'host' => (string) parse_url($url, PHP_URL_HOST),
                        'reason' => 'not_public',
                    ],
                    $this->logged[array_key_last($this->logged)][1],
                );
            }
        }
    }

    public function test_a_network_failure_is_a_gateway_exception_and_the_log_holds_no_secret(): void
    {
        $url = 'https://api.gateway.test/pay?key=' . self::SECRET;
        $mock = new MockHandler([
            new ConnectException('cURL error 28 for ' . $url, new Request('POST', $url)),
            new Response(500, [], 'body with ' . self::SECRET),
        ]);
        $http = $this->http($mock);

        try {
            $http->postJson($url, ['card' => self::SECRET], $http->bearer(self::SECRET));
            self::fail('a network failure must surface as GatewayException');
        } catch (GatewayException $e) {
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
        }

        $http->postJson($url, ['card' => self::SECRET]);

        self::assertSame(['payments.http.failed', 'api.gateway.test', ConnectException::class], [
            $this->logged[0][0],
            $this->logged[0][1]['host'],
            $this->logged[0][1]['error'],
        ]);
        $log = (string) json_encode($this->logged);
        self::assertStringContainsString('payments.http.failed', $log);
        self::assertStringContainsString('payments.http.status', $log);
        self::assertStringContainsString('api.gateway.test', $log);
        self::assertStringNotContainsString(self::SECRET, $log);
        self::assertStringNotContainsString('/pay', $log);
    }

    public function test_without_a_handler_the_client_is_built_on_curl_so_the_checked_address_is_the_one_called(): void
    {
        $client = ( new \ReflectionMethod(GatewayHttp::class, 'client') )->invoke(
            new GatewayHttp('payments.Demo', new OutboundHttp()),
        );
        $stack = $client->getConfig('handler');

        self::assertInstanceOf(\GuzzleHttp\HandlerStack::class, $stack);
        self::assertInstanceOf(
            \Flute\Core\Resilience\CurlTransport::class,
            ( new \ReflectionProperty(\GuzzleHttp\HandlerStack::class, 'handler') )->getValue($stack),
        );
    }

    private function http(MockHandler $mock): GatewayHttp
    {
        $config = require self::projectPath('config/resilience.php');

        return new GatewayHttp('payments.Demo', new OutboundHttp($config['http']), $mock, $this->logger());
    }

    private function logger(): AbstractLogger
    {
        return new class($this->logged) extends AbstractLogger {
            /** @param list<array{0: string, 1: array<string, mixed>}> $sink */
            public function __construct(
                private array &$sink,
            ) {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->sink[] = [(string) $message, $context];
            }
        };
    }
}
