<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\ExternalResult;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Real cache driver, token bucket and slot locks; only the network is mocked.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExternalApiIntegrationTest extends IntegrationTestCase
{
    public function test_cache_budget_and_stale_copy_work_on_the_real_stores(): void
    {
        $this->bootApp('/');

        $service = 'itest_' . bin2hex(random_bytes(4));
        $registry = new ExternalApiRegistry();
        $registry->register($service, 'https://api.example.test', null, [
            'rate' => ['limit' => 2, 'per' => 3600],
            'concurrency' => 1,
        ]);
        $mock = new MockHandler([
            new Response(200, [], '{"a":1}'),
            new Response(500),
            new Response(200, [], '{"b":2}'),
        ]);
        $api = new ExternalApi($registry, handler: $mock);

        self::assertSame(['a' => 1], $api->get($service, 'thing', ['id' => 1], 600, ['itest'])->data);
        self::assertSame(ExternalResult::FRESH, $api->get($service, 'thing', ['id' => 1], 600)->status);
        self::assertCount(2, $mock, 'The repeat is served by the cache.');
        self::assertSame(1, $api->budget($service)['used']);

        $api->expire($service, 'thing', ['id' => 1]);
        $stale = $api->get($service, 'thing', ['id' => 1], 600);

        self::assertSame(ExternalResult::STALE, $stale->status);
        self::assertSame(['a' => 1], $stale->data);
        self::assertSame(2, $api->budget($service)['used']);

        $refused = $api->get($service, 'other', [], 600);

        self::assertSame('rate_limited', $refused->reason);
        self::assertCount(1, $mock, 'A spent budget keeps the request at home.');

        $api->flushStats();

        self::assertSame(1, $api->stats($service)['stale']);
        self::assertSame(1, $api->stats($service)['unavailable']);

        $api->forgetTag('extapi.' . $service);

        self::assertNull($api->cached($service, 'thing', ['id' => 1], 600));
    }
}
