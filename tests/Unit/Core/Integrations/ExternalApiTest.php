<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Services\FileLockService;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use RuntimeException;

final class ExternalApiTest extends ExternalApiTestCase
{
    private const SECRET = 'S3CR3TKEYVALUE';

    public function test_a_fresh_answer_is_cached_and_a_repeat_costs_neither_network_nor_budget(): void
    {
        $api = $this->api([self::json(['a' => 1])]);

        $first = $api->get('demo', '/thing', ['id' => 7], 600);
        $second = $api->get('demo', 'thing', ['id' => 7], 600);

        self::assertSame(ExternalResult::FRESH, $first->status);
        self::assertSame(['a' => 1], $first->data);
        self::assertSame($this->now, $first->fetchedAt?->getTimestamp());
        self::assertSame(ExternalResult::FRESH, $second->status);
        self::assertSame(['a' => 1], $second->data);
        self::assertTrue($second->ok());
        self::assertFalse($second->isStale());
        self::assertCount(1, $this->requests);
        self::assertCount(1, $this->spent, 'A cache hit must not spend the budget.');
    }

    public function test_after_the_fresh_window_a_failing_network_serves_the_old_answer_as_stale(): void
    {
        $api = $this->api([self::json(['a' => 1]), new Response(500), self::json(['a' => 2])]);

        $api->get('demo', 'thing', [], 600);
        $fetchedAt = $this->now;
        $this->now += 601;

        $stale = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::STALE, $stale->status);
        self::assertTrue($stale->ok());
        self::assertTrue($stale->isStale());
        self::assertSame(['a' => 1], $stale->data);
        self::assertSame($fetchedAt, $stale->fetchedAt?->getTimestamp());

        $fresh = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::FRESH, $fresh->status);
        self::assertSame(['a' => 2], $fresh->data);
        self::assertSame($this->now, $fresh->fetchedAt?->getTimestamp());
    }

    public function test_a_stale_copy_is_not_served_past_the_stale_window(): void
    {
        $api = $this->api([self::json(['a' => 1]), new Response(500)]);

        $api->get('demo', 'thing', [], 600, staleTtl: 100);
        $this->now += 701;

        self::assertSame(ExternalResult::UNAVAILABLE, $api->get('demo', 'thing', [], 600, staleTtl: 100)->status);
    }

    public function test_not_found_is_remembered_for_the_negative_window_only(): void
    {
        $api = $this->api([new Response(404), self::json(['a' => 1])]);

        $missing = $api->get('demo', 'thing', [], 600, negativeTtl: 60);
        $again = $api->get('demo', 'thing', [], 600, negativeTtl: 60);

        self::assertSame(ExternalResult::MISSING, $missing->status);
        self::assertNull($missing->data);
        self::assertFalse($missing->ok());
        self::assertSame(ExternalResult::MISSING, $again->status);
        self::assertCount(1, $this->requests);

        $this->now += 61;

        self::assertSame(ExternalResult::FRESH, $api->get('demo', 'thing', [], 600, negativeTtl: 60)->status);
        self::assertCount(2, $this->requests);
    }

    public function test_an_empty_answer_is_missing_and_a_call_may_name_its_own_missing_statuses(): void
    {
        $api = $this->api([new Response(200, [], '{}'), new Response(401), new Response(401)]);

        self::assertSame(ExternalResult::MISSING, $api->get('demo', 'empty', [], 600)->status);
        self::assertSame(
            ExternalResult::MISSING,
            $api->get('demo', 'hidden', [], 600, missingStatuses: [401, 404])->status,
        );
        self::assertSame(ExternalResult::UNAVAILABLE, $api->get('demo', 'denied', [], 600)->status);
    }

    public function test_a_network_failure_without_a_copy_is_unavailable_and_is_not_remembered(): void
    {
        $api = $this->api([
            new ConnectException('timed out', new Request('GET', 'https://api.example.test/thing')),
            self::json(['a' => 1]),
        ]);

        $failed = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::UNAVAILABLE, $failed->status);
        self::assertSame('timeout', $failed->reason);
        self::assertNull($failed->data);
        self::assertNull($failed->fetchedAt);
        self::assertSame([], $this->cacheKeys('extapi.demo.v1.'));
        self::assertNull($api->cached('demo', 'thing', [], 600));

        self::assertSame(ExternalResult::FRESH, $api->get('demo', 'thing', [], 600)->status);
    }

    public function test_a_refused_key_is_unavailable_logged_and_not_cached(): void
    {
        $api = $this->api([new Response(403, [], 'Forbidden')]);

        $result = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::UNAVAILABLE, $result->status);
        self::assertSame('http_4xx', $result->reason);
        self::assertSame([], $this->cacheKeys('extapi.demo.v1.'));
        self::assertSame('extapi.failed', $this->logger->records[0]['message'] ?? null);
        self::assertSame(403, $this->logger->records[0]['context']['status'] ?? null);
    }

    public function test_an_exhausted_budget_closes_the_network_and_serves_what_is_left(): void
    {
        $api = $this->api([self::json(['a' => 1])]);
        $api->get('demo', 'thing', [], 600);
        $this->now += 601;

        $this->limiter = static function (array $criteria): void {
            if ($criteria === ['extapi', 'demo']) {
                throw new TooManyRequestsException('', 30);
            }
        };

        $stale = $api->get('demo', 'thing', [], 600);
        $none = $api->get('demo', 'other', [], 600);

        self::assertSame(ExternalResult::STALE, $stale->status);
        self::assertSame(['a' => 1], $stale->data);
        self::assertSame(ExternalResult::UNAVAILABLE, $none->status);
        self::assertSame('rate_limited', $none->reason);
        self::assertCount(1, $this->requests);
    }

    public function test_the_ip_limit_counts_cache_misses_and_never_cache_hits(): void
    {
        $this->ip = '203.0.113.9';
        $perIp = 0;
        $this->limiter = static function (array $criteria) use (&$perIp): void {
            if ($criteria === ['extapi', 'demo', 'ip', '203.0.113.9'] && ++$perIp > 2) {
                throw new TooManyRequestsException('', 30);
            }
        };
        $api = $this->api([self::json(['n' => 1]), self::json(['n' => 2])]);

        $api->get('demo', 'one', [], 600);
        $api->get('demo', 'two', [], 600);
        $third = $api->get('demo', 'three', [], 600);
        $hit = $api->get('demo', 'one', [], 600);

        self::assertSame(ExternalResult::UNAVAILABLE, $third->status);
        self::assertSame('ip_limited', $third->reason);
        self::assertSame(ExternalResult::FRESH, $hit->status);
        self::assertSame(3, $perIp, 'Only the three misses reach the per-IP counter.');
        self::assertCount(2, $this->requests);
        self::assertNotContains(['extapi', 'demo'], array_slice($this->spent, 4), 'A refused IP spends no budget.');
    }

    public function test_without_a_visitor_the_ip_limit_does_not_apply(): void
    {
        $this->ip = null;
        $api = $this->api([self::json(['n' => 1])]);

        $api->get('demo', 'one', [], 600);

        self::assertSame([['extapi', 'demo']], $this->spent);
    }

    public function test_a_broken_limit_store_closes_the_network(): void
    {
        $this->limiter = static function (): void {
            throw new RuntimeException('bucket table is gone');
        };
        $api = $this->api([self::json(['a' => 1])]);

        $result = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::UNAVAILABLE, $result->status);
        self::assertSame('limiter_unavailable', $result->reason);
        self::assertSame([], $this->requests);
    }

    public function test_repeated_server_errors_open_the_breaker_until_the_cooldown_passes(): void
    {
        $api = $this->api([...array_fill(0, 5, new Response(500)), self::json(['a' => 1])]);

        foreach (range(1, 5) as $i) {
            self::assertSame('http_5xx', $api->get('demo', "p{$i}", [], 600)->reason);
        }

        $spent = count($this->spent);
        $blocked = $api->get('demo', 'p6', [], 600);

        self::assertSame('circuit_open', $blocked->reason);
        self::assertCount(5, $this->requests);
        self::assertCount($spent, $this->spent, 'An open breaker spends no budget.');

        $this->now += 61;

        self::assertSame(ExternalResult::FRESH, $api->get('demo', 'p6', [], 600)->status);
    }

    public function test_expire_keeps_the_copy_as_stale_and_forget_drops_it(): void
    {
        $api = $this->api([self::json(['a' => 1]), new Response(503), new Response(503)]);
        $api->get('demo', 'thing', ['id' => 1], 600);

        $api->expire('demo', 'thing', ['id' => 1]);

        self::assertSame(ExternalResult::STALE, $api->cached('demo', 'thing', ['id' => 1], 600)?->status);
        self::assertCount(1, $this->requests, 'expire() itself makes no request.');

        $stale = $api->get('demo', 'thing', ['id' => 1], 600);

        self::assertCount(2, $this->requests);
        self::assertSame(ExternalResult::STALE, $stale->status);
        self::assertSame(['a' => 1], $stale->data);

        $api->forget('demo', 'thing', ['id' => 1]);

        self::assertSame(ExternalResult::UNAVAILABLE, $api->get('demo', 'thing', ['id' => 1], 600)->status);
    }

    public function test_the_api_key_reaches_the_service_and_nothing_else(): void
    {
        $api = $this->api([
            self::json(['a' => 1]),
            new Response(403, [], 'bad key ' . self::SECRET),
            new Response(500),
        ], auth: static fn(): array => ['query' => ['key' => self::SECRET], 'headers' => ['X-Token' => self::SECRET]]);

        $api->get('demo', 'thing', ['id' => 1], 600);
        $denied = $api->get('demo', 'denied', [], 600);
        $failed = $api->get('demo', 'failed', [], 600);

        self::assertStringContainsString('key=' . self::SECRET, $this->requests[0]->getUri()->getQuery());
        self::assertSame(self::SECRET, $this->requests[0]->getHeaderLine('X-Token'));

        $stored = serialize($this->cache->items);
        self::assertStringNotContainsString(self::SECRET, $stored);
        self::assertStringNotContainsString(self::SECRET, implode(' ', $this->cacheKeys('')));
        self::assertNotSame([], $this->logger->records);
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($this->logger->records));
        self::assertStringNotContainsString(self::SECRET, $denied->reason . $failed->reason);
    }

    public function test_a_call_made_as_someone_is_its_own_record_and_its_credential_stays_out_of_logs(): void
    {
        $api = $this->api([
            self::json(['who' => 'a']),
            self::json(['who' => 'b']),
            new Response(401),
        ], auth: static fn(): array => ['headers' => ['Client-Id' => 'app']]);
        $a = ['headers' => ['Authorization' => 'Bearer ' . self::SECRET]];
        $b = ['headers' => ['Authorization' => 'Bearer other']];

        self::assertSame(['who' => 'a'], $api->get('demo', 'me', [], 600, as: $a)->data);
        self::assertSame(['who' => 'b'], $api->get('demo', 'me', [], 600, as: $b)->data);
        self::assertSame(['who' => 'a'], $api->get('demo', 'me', [], 600, as: $a)->data);
        self::assertCount(2, $this->requests);
        self::assertSame('Bearer ' . self::SECRET, $this->requests[0]->getHeaderLine('Authorization'));
        self::assertSame('app', $this->requests[0]->getHeaderLine('Client-Id'));

        self::assertSame('http_4xx', $api->get('demo', 'refused', [], 600, staleTtl: 0, as: $a)->reason);
        self::assertStringNotContainsString(self::SECRET, serialize($this->cache->items));
        self::assertStringNotContainsString(self::SECRET, implode(' ', $this->cacheKeys('')));
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($this->logger->records));
    }

    public function test_a_service_without_its_key_is_unavailable_without_touching_anything(): void
    {
        $api = $this->api([self::json(['a' => 1])], auth: static fn(): ?array => null);

        $result = $api->get('demo', 'thing', [], 600);

        self::assertSame(ExternalResult::UNAVAILABLE, $result->status);
        self::assertSame('not_configured', $result->reason);
        self::assertSame([], $this->requests);
        self::assertSame([], $this->spent);
    }

    public function test_no_free_slot_refuses_the_request_instead_of_queueing(): void
    {
        $api = $this->api([self::json(['a' => 1])], ['concurrency' => 1]);
        $held = FileLockService::acquireLock($this->lockDir . '/extapi.demo.slot.0.lock');
        self::assertNotFalse($held);

        try {
            $busy = $api->get('demo', 'thing', [], 600);
        } finally {
            FileLockService::releaseLock($held);
        }

        self::assertSame(ExternalResult::UNAVAILABLE, $busy->status);
        self::assertSame('rate_limited', $busy->reason);
        self::assertSame([], $this->requests);

        self::assertSame(ExternalResult::FRESH, $api->get('demo', 'thing', [], 600)->status);
    }

    public function test_the_proxy_comes_from_the_settings_and_settings_beat_registered_defaults(): void
    {
        $api = $this->api(
            [self::json(['a' => 1])],
            ['proxy' => 'http://default:1', 'rate' => ['limit' => 10, 'per' => 60]],
            ['demo' => ['proxy' => 'http://user:pass@proxy.test:8080', 'rate' => ['limit' => 3, 'per' => 30]]],
        );

        $api->get('demo', 'thing', [], 600);

        self::assertSame('http://user:pass@proxy.test:8080', $this->mock->getLastOptions()['proxy'] ?? null);
        self::assertSame([3, 30], $this->spentLimits[0]);
        self::assertStringNotContainsString('pass', (string) json_encode($this->logger->records));
    }

    public function test_a_batch_fetches_only_the_misses_in_chunks_and_caches_each_id(): void
    {
        $ids = array_map(static fn(int $i): string => (string) ( 1000 + $i ), range(1, 150));
        $answer = static fn(array $chunk): Response => self::json([
            'rows' => array_map(static fn(string $id): array => ['id' => $id, 'v' => 'v' . $id], $chunk),
        ]);
        $split = static fn(array $data): array => array_column($data['rows'], null, 'id');

        $api = $this->api([
            $answer(array_slice($ids, 0, 40)),
            $answer(array_slice($ids, 40, 100)),
            // 1150 is absent from the answer: the service does not know it.
            $answer(array_slice($ids, 140, 9)),
        ]);

        $api->batch('demo', 'rows', 'ids', array_slice($ids, 0, 40), 600, $split);
        $results = $api->batch('demo', 'rows', 'ids', $ids, 600, $split);

        self::assertCount(3, $this->requests);
        self::assertCount(150, $results);
        self::assertSame(['id' => '1001', 'v' => 'v1001'], $results['1001']->data);
        self::assertSame(ExternalResult::FRESH, $results['1149']->status);
        self::assertSame(ExternalResult::MISSING, $results['1150']->status);
        parse_str($this->requests[1]->getUri()->getQuery(), $second);
        self::assertCount(100, explode(',', $second['ids']));
        self::assertCount(3, $this->spent, 'One budget unit per network request, not per id.');

        // Each id is its own record: one can be expired without the rest.
        $api->expire('demo', 'rows', ['ids' => '1001']);
        self::assertSame(ExternalResult::STALE, $api->cached('demo', 'rows', ['ids' => '1001'], 600)?->status);
        self::assertSame(ExternalResult::FRESH, $api->cached('demo', 'rows', ['ids' => '1002'], 600)?->status);
    }

    public function test_a_failed_batch_chunk_falls_back_per_id(): void
    {
        $split = static fn(array $data): array => array_column($data['rows'], null, 'id');
        $api = $this->api([self::json(['rows' => [['id' => 'a', 'v' => 1]]]), new Response(502)]);

        $api->batch('demo', 'rows', 'ids', ['a'], 600, $split);
        $this->now += 601;
        $results = $api->batch('demo', 'rows', 'ids', ['a', 'b'], 600, $split);

        self::assertSame(ExternalResult::STALE, $results['a']->status);
        self::assertSame(ExternalResult::UNAVAILABLE, $results['b']->status);
    }

    public function test_only_registered_services_and_relative_paths_are_accepted(): void
    {
        $api = $this->api([]);

        foreach ([
            ['nope', 'thing'],
            ['demo', 'https://evil.test/x'],
            ['demo', '//evil.test/x'],
        ] as [$service, $path]) {
            try {
                $api->get($service, $path, [], 600);
                self::fail("Expected [{$service}] [{$path}] to be rejected.");
            } catch (InvalidArgumentException) {
                self::assertSame([], $this->requests);
            }
        }
    }

    public function test_diagnostics_report_the_budget_and_the_share_of_stale_answers(): void
    {
        $this->remaining = 7.0;
        $api = $this->api([self::json(['a' => 1]), new Response(500)], ['rate' => ['limit' => 10, 'per' => 100]]);

        $api->get('demo', 'thing', [], 600);
        $api->get('demo', 'thing', [], 600);
        $this->now += 601;
        $api->get('demo', 'thing', [], 600);
        $api->flushStats();

        $budget = $api->budget('demo');
        $stats = $api->stats('demo');

        self::assertSame(['limit' => 10, 'used' => 3, 'resets_at' => $this->now + 30], $budget);
        self::assertSame(1, $stats['fetched']);
        self::assertSame(1, $stats['cached']);
        self::assertSame(1, $stats['stale']);
        self::assertSame(0, $stats['unavailable']);
    }

    public function test_a_budget_set_to_zero_reports_nothing_spent_instead_of_failing(): void
    {
        $api = $this->api([], ['rate' => ['limit' => 0, 'per' => 60]]);

        self::assertSame(['limit' => 0, 'used' => 0, 'resets_at' => $this->now], $api->budget('demo'));
    }

    public function test_a_miss_waits_for_the_process_already_fetching_the_record_and_reads_its_answer(): void
    {
        $api = $this->api([self::json(['a' => 2])]);
        $key = 'extapi.demo.v1.' . sha1("thing\n");
        $holder = $this->holdInAnotherProcess("{$this->lockDir}/{$key}.lock", 300);
        $reads = 0;
        // The other process stores its answer while this one waits for the lock.
        $this->cache->tap = function (string $operation, string $read) use ($key, &$reads): void {
            if ($operation === 'get' && $read === $key && ++$reads === 2) {
                $this->cache->items[$key] = [
                    'v' => 1,
                    'data' => ['a' => 1],
                    'missing' => false,
                    'fetched_at' => $this->now,
                    'until' => $this->now + 600,
                    'expired' => false,
                    'tags' => [],
                ];
            }
        };

        try {
            $result = $api->get('demo', 'thing', [], 600);
        } finally {
            proc_close($holder);
        }

        self::assertSame(ExternalResult::FRESH, $result->status);
        self::assertSame(['a' => 1], $result->data);
        self::assertSame([], $this->requests, 'The waiter reads the cache, not the network.');
        self::assertSame([], $this->spent);
    }

    public function test_a_miss_that_outwaits_the_fetching_process_serves_the_copy_or_is_unavailable(): void
    {
        $api = $this->api([self::json(['a' => 1]), self::json(['a' => 2])]);
        $api->get('demo', 'thing', [], 600);
        $this->now += 601;
        $key = $this->cacheKeys('extapi.demo.v1.')[0];
        $held = FileLockService::acquireLock("{$this->lockDir}/{$key}.lock");
        $other = FileLockService::acquireLock($this->lockDir . '/extapi.demo.v1.' . sha1("other\n") . '.lock');
        self::assertNotFalse($held);
        self::assertNotFalse($other);

        try {
            $stale = $api->get('demo', 'thing', [], 600);
            $none = $api->get('demo', 'other', [], 600);
        } finally {
            FileLockService::releaseLock($held);
            FileLockService::releaseLock($other);
        }

        self::assertSame(ExternalResult::STALE, $stale->status);
        self::assertSame(ExternalResult::UNAVAILABLE, $none->status);
        self::assertSame('busy', $none->reason);
        self::assertCount(1, $this->requests);

        self::assertSame(['a' => 2], $api->get('demo', 'thing', [], 600)->data, 'A free lock lets the next miss out.');
    }

    public function test_a_batch_waits_for_the_same_batch_of_another_process(): void
    {
        $api = $this->api([]);
        $key = 'extapi.demo.v1.' . sha1("things\n" . http_build_query(['ids' => '7']));
        $holder = $this->holdInAnotherProcess(
            $this->lockDir . '/extapi.demo.batch.' . sha1("things\n7") . '.lock',
            300,
        );
        $reads = 0;
        $this->cache->tap = function (string $operation, string $read) use ($key, &$reads): void {
            if ($operation === 'get' && $read === $key && ++$reads === 2) {
                $this->cache->items[$key] = [
                    'v' => 1,
                    'data' => ['id' => 7],
                    'missing' => false,
                    'fetched_at' => $this->now,
                    'until' => $this->now + 600,
                    'expired' => false,
                    'tags' => [],
                ];
            }
        };

        try {
            $results = $api->batch('demo', 'things', 'ids', ['7'], 600, static fn(array $data): array => $data);
        } finally {
            proc_close($holder);
        }

        self::assertSame(['id' => 7], $results['7']->data);
        self::assertSame([], $this->requests);
    }

    public function test_without_a_place_for_locks_a_miss_still_goes_out(): void
    {
        $api = $this->api([self::json(['a' => 1])]);
        mkdir($this->lockDir, 0o500);

        try {
            $result = $api->get('demo', 'thing', [], 600);
        } finally {
            chmod($this->lockDir, 0o700);
        }

        self::assertSame(ExternalResult::FRESH, $result->status);
    }

    public function test_a_failing_statistics_store_never_breaks_the_answer(): void
    {
        $api = $this->api([self::json(['a' => 1])]);
        $this->cache->tap = static function (string $operation, string $key): void {
            if (str_ends_with($key, '.stats')) {
                throw new RuntimeException('The cache is down.');
            }
        };

        $first = $api->get('demo', 'thing', [], 600);

        for ($i = 0; $i < 60; $i++) {
            $api->get('demo', 'thing', [], 600);
        }

        $api->flushStats();

        self::assertSame(ExternalResult::FRESH, $first->status);
        self::assertSame(ExternalResult::FRESH, $api->get('demo', 'thing', [], 600)->status);
        self::assertCount(1, $this->requests);
    }

    /** @return resource a process holding the lock for $ms milliseconds */
    private function holdInAnotherProcess(string $file, int $ms): mixed
    {
        mkdir(dirname($file), 0o755, true);
        $process = proc_open(
            [
                PHP_BINARY,
                '-r',
                '$h = fopen($argv[1], "c+"); flock($h, LOCK_EX); echo "held"; usleep((int) $argv[2] * 1000);',
                $file,
                (string) $ms,
            ],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        self::assertSame('held', fread($pipes[1], 4));

        return $process;
    }
}
