<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Exceptions\PackagePreparingException;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

final class PlatformPackageClientTest extends FluteTestCase
{
    public function test_one_authenticated_request_refreshes_the_installation_grant(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{"payload":"p","signature":"s"}')]));
        $stack->push(Middleware::history($history));
        $client = new PlatformClient(new Client(['handler' => $stack]), baseUrl: 'https://example.test');

        self::assertSame(['payload' => 'p', 'signature' => 's'], $client->installationGrant('token'));
        self::assertCount(1, $history);
        self::assertSame('/v2/modules/grant', $history[0]['request']->getUri()->getPath());
        self::assertSame('Bearer token', $history[0]['request']->getHeaderLine('Authorization'));
        self::assertSame(1, $history[0]['options']['connect_timeout']);
        self::assertSame(3, $history[0]['options']['timeout']);
    }

    public function test_the_catalogue_is_read_page_by_page_until_the_platform_says_it_ended(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"items":[{"n":1},{"n":2}],"has_more":true,"next_cursor":"2"}'),
            new Response(200, [], '{"items":[{"n":3}],"has_more":false}'),
        ]));
        $stack->push(Middleware::history($history));
        $client = new PlatformClient(new Client(['handler' => $stack]), baseUrl: 'https://example.test');

        self::assertSame(['items' => [['n' => 1], ['n' => 2], ['n' => 3]]], $client->catalog(['type' => 'module']));
        self::assertCount(2, $history);
        self::assertSame('type=module', $history[0]['request']->getUri()->getQuery());
        self::assertSame('type=module&cursor=2', $history[1]['request']->getUri()->getQuery());
    }

    public function test_a_catalogue_that_never_ends_is_cut_after_ten_pages(): void
    {
        $page = '{"items":[{"n":1}],"has_more":true,"next_cursor":"1"}';
        $stack = HandlerStack::create(new MockHandler(array_fill(0, 12, new Response(200, [], $page))));
        $client = new PlatformClient(new Client(['handler' => $stack]), baseUrl: 'https://example.test');

        self::assertCount(10, $client->catalog([])['items']);
    }

    public function test_manifest_and_ticket_send_the_same_php_and_loader_target(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200), new Response(200)]));
        $stack->push(Middleware::history($history));
        $client = new PlatformClient(new Client(['handler' => $stack]), baseUrl: 'https://example.test');
        $runtime = new PackageRuntime('8.4', 'ts', true, false);

        $client->manifest('token', 'test-module', '1.0.0', $runtime);
        $client->downloadTicket('token', 'test-module', '1.0.0', $runtime);

        parse_str($history[0]['request']->getUri()->getQuery(), $query);
        self::assertSame(['php_version' => '8.4', 'thread_safety' => 'ts'], $query);
        self::assertSame(
            ['slug' => 'test-module', 'version' => '1.0.0'] + $query,
            json_decode((string) $history[1]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function test_pending_package_preserves_retry_after_without_sleeping(): void
    {
        $pending = new Response(503, ['Retry-After' => '29'], '{"code":"release.encoding_pending"}');
        $stack = HandlerStack::create(new MockHandler([$pending]));
        $client = new PlatformClient(
            new Client(['handler' => $stack, 'http_errors' => false]),
            static function (int $ms): void {
                self::fail('Package preparation must return to the poller');
            },
            baseUrl: 'https://example.test',
        );

        try {
            $client->manifest('token', 'test-module', '1.0.0');
            self::fail('Expected package preparation');
        } catch (PackagePreparingException $e) {
            self::assertSame(29, $e->retryAfter);
            self::assertSame(503, $e->httpStatus());
        }
    }

    public function test_a_package_evicted_after_ticket_can_return_to_preparing(): void
    {
        $pending = new Response(503, ['Retry-After' => '2'], '{"code":"release.encoding_pending"}');
        $stack = HandlerStack::create(new MockHandler([$pending]));
        $client = new PlatformClient(new Client([
            'handler' => $stack,
            'http_errors' => false,
        ]), baseUrl: 'https://example.test');
        $dest = tempnam(sys_get_temp_dir(), 'flute-package-');
        self::assertIsString($dest);

        try {
            $client->download('https://example.test/download', $dest);
            self::fail('Expected package preparation');
        } catch (PackagePreparingException $e) {
            self::assertSame(2, $e->retryAfter);
        } finally {
            unlink($dest);
        }
    }
}
