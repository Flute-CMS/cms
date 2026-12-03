<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Exceptions\PlatformAuthException;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Exceptions\PlatformRateLimitException;
use Flute\Core\Platform\PlatformApi;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Throwable;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlatformApiTest extends IntegrationTestCase
{
    private const TOKEN = 'q3b-installation-token';

    /** @var list<array{request: Request}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();
    }

    public function test_call_is_made_with_the_installation_token_inside_v2(): void
    {
        $api = $this->api([new Response(200, ['X-Request-Id' => 'r1'], '{"job":"j1"}'), new Response(200, [], '[]')]);

        self::assertTrue($api->available());
        self::assertSame(
            ['job' => 'j1'],
            $api->call('post', '/v2/demos/jobs', ['map' => 'de_dust2'], idempotent: true),
        );

        $request = $this->sent[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v2/demos/jobs', $request->getUri()->getPath());
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
        self::assertNotSame('', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame('{"map":"de_dust2"}', (string) $request->getBody());

        $api->call('GET', 'demos/usage', ['month' => '2026-10']);
        $request = $this->sent[1]['request'];
        self::assertSame('/v2/demos/usage', $request->getUri()->getPath());
        self::assertSame('month=2026-10', $request->getUri()->getQuery());
        self::assertSame('', $request->getHeaderLine('Idempotency-Key'));
    }

    public function test_without_activation_nothing_is_sent(): void
    {
        $api = $this->api([], token: null);

        self::assertFalse($api->available());

        try {
            $api->call('GET', 'demos/usage');
            self::fail('A call left an inactive site.');
        } catch (PlatformAuthException $e) {
            self::assertSame('installation.inactive', $e->envelopeCode());
        }
        self::assertSame([], $this->sent);
    }

    public function test_a_module_cannot_reach_the_installation_endpoints_or_leave_v2(): void
    {
        $api = $this->api([]);

        foreach ([
            ['POST',  'installations/deactivate'],
            ['POST',  '/v2/installations/sync'],
            ['POST',  'Installations/activate'],
            ['GET',   '../admin'],
            ['GET',   '%69nstallations/sync'],
            ['GET',   'demos/%2e%2e/installations'],
            ['GET',   'demos/../../x'],
            ['GET',   'https://evil.example/x'],
            ['GET',   '//evil.example/x'],
            ['GET',   'demos/usage?token=1'],
            ['GET',   ''],
            ['TRACE', 'demos/usage'],
        ] as [$method, $path]) {
            try {
                $api->call($method, $path);
                self::fail("{$method} {$path} was sent");
            } catch (InvalidArgumentException) {
                self::assertSame([], $this->sent);
            }
        }
    }

    public function test_refusals_keep_their_kind_and_never_show_the_token(): void
    {
        $api = $this->api([
            new Response(401, [], '{"code":"installation.revoked","message":"Revoked"}'),
            new Response(429, [], '{"code":"rate.limited"}'),
            new Response(402, [], '{"code":"demos.quota_exceeded","message":"Quota"}'),
            ...array_fill(
                0,
                3,
                new ConnectException('cURL error 28 with Bearer ' . self::TOKEN, new Request('GET', '/v2/x')),
            ),
        ]);

        $seen = [];
        foreach ([
            PlatformAuthException::class,
            PlatformRateLimitException::class,
            PlatformException::class,
            PlatformException::class,
        ] as $class) {
            try {
                $api->call('GET', 'demos/usage');
                self::fail('A refusal was swallowed.');
            } catch (Throwable $e) {
                self::assertInstanceOf($class, $e);
                self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
                $seen[] = $e instanceof PlatformException ? $e->envelopeCode() : '';
            }
        }

        self::assertSame(
            ['installation.revoked', 'rate.limited', 'demos.quota_exceeded', 'platform.unreachable'],
            $seen,
        );
    }

    /** @param list<Response|Throwable> $answers */
    private function api(array $answers, ?string $token = self::TOKEN): PlatformApi
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));

        return new PlatformApi(
            new PlatformClient(new Client(['handler' => $stack, 'http_errors' => false])),
            static fn(): ?string => $token,
        );
    }
}
