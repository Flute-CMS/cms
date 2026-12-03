<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Resilience;

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

final class OutboundHttpTest extends FluteTestCase
{
    private int $now = 1_000_000;

    public function test_budgets_resolve_from_config_per_doc_table_and_fall_back_to_defaults(): void
    {
        $config = require self::projectPath('config/resilience.php');
        $factory = new OutboundHttp($config['http']);

        self::assertSame([3.0, 10.0], $factory->budget('steam'));
        self::assertSame([1.0, 2.0], $factory->budget('discord_webhook'));
        self::assertSame([1.0, 2.0], $factory->budget('discord_bot'));
        self::assertSame([2.0, 3.0], $factory->budget('captcha'));
        self::assertSame([5.0, 10.0], $factory->budget('marketplace'));

        self::assertSame([2.0, 5.0], $factory->budget('some_new_api'));
    }

    public function test_a_dotted_service_falls_back_to_the_row_of_its_prefix(): void
    {
        $factory = new OutboundHttp([
            'services' => [
                'payments' => ['connect_timeout' => 3.0, 'timeout' => 10.0],
                'payments.slow' => ['connect_timeout' => 4.0, 'timeout' => 30.0],
            ],
        ]);

        self::assertSame([3.0, 10.0], $factory->budget('payments.stripe'));
        self::assertSame([4.0, 30.0], $factory->budget('payments.slow'));
        self::assertSame([2.0, 5.0], $factory->budget('other.stripe'));
        self::assertSame([2.0, 5.0], $factory->budget('paymentsX'));
    }

    public function test_a_caller_timeout_counts_only_where_the_config_row_names_none(): void
    {
        $factory = new OutboundHttp([
            'connect_timeout' => 2.0,
            'timeout' => 5.0,
            'services' => ['steam' => ['connect_timeout' => 3.0, 'timeout' => 10.0]],
        ]);

        self::assertSame([15.0, 120.0], $factory->budget('downloads', ['connect_timeout' => 15, 'timeout' => 120]));
        self::assertSame([3.0, 10.0], $factory->budget('steam', ['connect_timeout' => 15, 'timeout' => 120]));
        self::assertSame([2.0, 5.0], $factory->budget('downloads', ['timeout' => 0]), 'zero would mean no limit');

        $mock = new MockHandler([new Response(200, [], 'ok')]);
        $factory->make('downloads', ['handler' => $mock, 'timeout' => 120])->get('https://files.example/a');

        self::assertSame(120.0, $mock->getLastOptions()['timeout']);
        self::assertSame(2.0, $mock->getLastOptions()['connect_timeout']);
    }

    public function test_a_proxy_named_by_the_service_row_is_used_unless_the_caller_passes_one(): void
    {
        $factory = new OutboundHttp(['services' => ['textures' => ['proxy' => 'http://egress:8888']]]);

        $mock = new MockHandler([new Response(200), new Response(200), new Response(200)]);
        $factory->make('textures', ['handler' => $mock])->get('https://a.example/');
        self::assertSame('http://egress:8888', $mock->getLastOptions()['proxy']);

        $factory->make('textures', ['handler' => $mock, 'proxy' => 'http://own:1'])->get('https://a.example/');
        self::assertSame('http://own:1', $mock->getLastOptions()['proxy']);

        $factory->make('other', ['handler' => $mock])->get('https://a.example/');
        self::assertArrayNotHasKey('proxy', $mock->getLastOptions());
    }

    public function test_budget_defaults_are_two_and_five_seconds_without_any_config(): void
    {
        $factory = new OutboundHttp();

        self::assertSame(
            [OutboundHttp::DEFAULT_CONNECT_TIMEOUT, OutboundHttp::DEFAULT_TIMEOUT],
            $factory->budget('anything'),
        );
        self::assertSame([2.0, 5.0], $factory->budget('anything'));
    }

    public function test_client_applies_budgets_and_service_header_to_outgoing_requests(): void
    {
        $config = require self::projectPath('config/resilience.php');
        $factory = new OutboundHttp($config['http']);

        $mock = new MockHandler([new Response(200, [], 'ok')]);
        $client = $factory->make('steam', ['handler' => $mock, 'base_uri' => 'https://steam.example/']);

        $response = $client->get('api/info');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(3.0, $mock->getLastOptions()['connect_timeout']);
        self::assertSame(10.0, $mock->getLastOptions()['timeout']);
        self::assertSame('steam', $mock->getLastRequest()->getHeaderLine('X-Flute-Service'));
        self::assertFalse($mock->getLastRequest()->hasHeader('X-Request-Id'));
    }

    public function test_connect_timeout_is_logged_as_structured_warning_and_rethrown(): void
    {
        $logger = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };

        $factory = new OutboundHttp(['connect_timeout' => 2.0, 'timeout' => 5.0], null, $logger);

        $mock = new MockHandler([
            new ConnectException('cURL error 28: timed out', new Request('GET', 'https://steam.example/api')),
        ]);
        $client = $factory->make('steam', ['handler' => $mock]);

        $caught = null;

        try {
            $client->get('https://steam.example/api');
        } catch (ConnectException $e) {
            $caught = $e;
        }

        self::assertNotNull($caught, 'original ConnectException must be rethrown');
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0][0]);
        self::assertSame('outbound.http.timeout', $logger->records[0][1]);
        self::assertSame(
            ['service' => 'steam', 'host' => 'steam.example', 'budget_ms' => 5000],
            $logger->records[0][2],
        );
    }

    public function test_open_breaker_short_circuits_with_connect_exception_without_hitting_the_network(): void
    {
        $breaker = new CircuitBreaker(
            new ArrayAdapterCacheDriver([], new NullLogger()),
            ['failure_threshold' => 1, 'cooldown_seconds' => 60],
            fn(): int => $this->now,
        );
        $factory = new OutboundHttp([], $breaker, new NullLogger());

        $mock = new MockHandler([
            new ConnectException('cURL error 7: refused', new Request('GET', 'https://discord.example/api')),
            new Response(200, [], 'ok'),
        ]);
        $client = $factory->make('discord_bot', ['handler' => $mock]);

        try {
            $client->get('https://discord.example/api');
            self::fail('first call should surface the network failure');
        } catch (ConnectException $e) {
            self::assertStringContainsString('cURL error 7', $e->getMessage());
        }

        self::assertSame(CircuitBreaker::STATE_OPEN, $breaker->state('discord_bot'));
        self::assertSame(1, $mock->count(), 'queued success response not consumed yet');

        try {
            $client->get('https://discord.example/api');
            self::fail('open breaker should reject the call');
        } catch (ConnectException $e) {
            self::assertStringContainsString('circuit open', $e->getMessage());
        }

        self::assertSame(1, $mock->count(), 'open breaker never reached the handler');

        $this->now += 60;
        $response = $client->get('https://discord.example/api');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('discord_bot'));
    }

    public function test_successful_response_records_breaker_success(): void
    {
        $cache = new ArrayAdapterCacheDriver([], new NullLogger());
        $breaker = new CircuitBreaker($cache, ['failure_threshold' => 2], fn(): int => $this->now);
        $factory = new OutboundHttp([], $breaker, new NullLogger());

        // One failure on record; a successful call must reset the count.
        $breaker->failure('steam');

        $mock = new MockHandler([new Response(204)]);
        $client = $factory->make('steam', ['handler' => $mock]);
        $client->get('https://steam.example/api');

        $breaker->failure('steam');

        self::assertSame(CircuitBreaker::STATE_CLOSED, $breaker->state('steam'));
        self::assertTrue($breaker->allow('steam'));
    }
}
