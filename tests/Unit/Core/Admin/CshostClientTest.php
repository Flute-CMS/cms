<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Services\CshostClient;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Fixtures follow the documented API v2 answers; the lgsl `s`/`b` shape of `data` is assumed from the MyArena sibling, not recorded live.
 */
final class CshostClientTest extends FluteTestCase
{
    /** @var array<int, mixed>|\ArrayAccess<int, array<mixed>> */
    private array|\ArrayAccess $sent = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_status_reads_lgsl_facts_and_the_server_address(): void
    {
        $client = $this->client(self::json([
            'status' => 'ok',
            'online' => '1',
            'data' => [
                'b' => ['type' => 'source'],
                's' => [
                    'game' => 'csgo',
                    'name' => 'Arena #1',
                    'map' => 'de_mirage',
                    'players' => '12',
                    'playersmax' => '24',
                ],
            ],
            'server_id' => '4821',
            'server_address' => '82.118.19.206:27024',
            'server_maxslots' => '32',
        ]));

        $status = $client->status('tok en');

        self::assertSame(
            [
                'online' => true,
                'state' => 'running',
                'players' => 12,
                'maxPlayers' => 24,
                'map' => 'de_mirage',
                'hostname' => 'Arena #1',
                'game' => '730',
                'ip' => '82.118.19.206',
                'port' => 27024,
                'server_id' => 4821,
            ],
            $status,
        );

        $uri = $this->sentUri();
        self::assertSame('https://cshost.com.ua/api2&token=tok%20en&query=status', $uri);
    }

    public function test_online_two_and_above_is_offline(): void
    {
        $status = $this->client(self::json(['status' => 'OK', 'online' => '2', 'server_maxslots' => '20']))->status(
            't',
        );

        self::assertFalse($status['online']);
        self::assertSame('offline', $status['state']);
        self::assertSame(20, $status['maxPlayers']);
    }

    public function test_import_row_without_hostname_falls_back_to_the_address(): void
    {
        $rows = $this->client(self::json([
            'status' => 'OK',
            'online' => '3',
            'server_id' => '7',
            'server_address' => '91.211.118.7:27086',
        ]))->listServers('t');

        self::assertSame(
            [[
                'external_id' => '7',
                'identifier' => '7',
                'name' => '91.211.118.7:27086',
                'ip' => '91.211.118.7',
                'port' => 27086,
                'suspended' => false,
                'game' => '',
            ]],
            $rows,
        );
    }

    public function test_token_error_becomes_the_credentials_message(): void
    {
        $this->expectExceptionMessage('admin-server.import.errors.invalid_credentials');

        $this->client(self::json(['status' => 'error', 'message' => 'token error']))->status('bad');
    }

    public function test_console_command_is_sent_as_consolecmd(): void
    {
        $this->client(self::json(['status' => 'OK', 'message' => 'Run console command exec cw.cfg']))->sendCommand(
            't',
            'exec cw.cfg',
        );

        self::assertStringEndsWith('&query=consolecmd&cmd=exec%20cw.cfg', $this->sentUri());
    }

    public function test_restart_is_refused_without_a_request(): void
    {
        try {
            $this->client()->power('t', 'restart');
            self::fail('restart must be refused');
        } catch (RuntimeException $e) {
            self::assertSame('admin-server.panel.errors.restart_unsupported', $e->getMessage());
        }

        self::assertSame([], $this->sent);
    }

    private function sentUri(): string
    {
        $request = $this->sent[0]['request'] ?? null;
        self::assertInstanceOf(RequestInterface::class, $request);

        return (string) $request->getUri();
    }

    private function client(Response ...$responses): CshostClient
    {
        $stack = HandlerStack::create(new MockHandler(array_values($responses)));
        $stack->push(Middleware::history($this->sent));

        return new CshostClient(new Client(['handler' => $stack]));
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body): Response
    {
        return new Response(
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
            json_encode($body, JSON_THROW_ON_ERROR),
        );
    }
}
