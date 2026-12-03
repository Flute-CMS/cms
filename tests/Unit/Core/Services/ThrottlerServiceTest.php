<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\Bucket;
use Flute\Core\Database\Repositories\BucketRepository;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Services\ThrottlerService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use RuntimeException;

final class ThrottlerServiceTest extends FluteTestCase
{
    public function test_rejects_inputs_that_would_break_rate_limits(): void
    {
        $repo = new InMemoryBucketRepository();
        $db = $this->database($calls);
        $service = new ThrottlerService(true, $repo, $db, static fn(): int => 1000);

        foreach ([
            [[], 1, 60, null, null, 'criteria'],
            [['ip' => '127.0.0.1'], 0, 60, null, null, 'supply'],
            [['ip' => '127.0.0.1'], 1, 0, null, null, 'interval'],
            [['ip' => '127.0.0.1'], 1, 60, 0, null, 'rustiness'],
            [['ip' => '127.0.0.1'], 1, 60, null, 0, 'cost'],
            [['bad' => ['nested']], 1, 60, null, null, 'scalar'],
        ] as [$criteria, $supply, $interval, $rustiness, $cost, $message]) {
            try {
                $service->throttle($criteria, $supply, $interval, $rustiness, false, $cost);
                self::fail("Expected invalid {$message} to be rejected.");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        self::assertSame(0, $calls['begin'], 'Invalid input must fail before opening a transaction.');
        self::assertSame([], $repo->buckets);
    }

    public function test_simulated_request_does_not_mutate_bucket(): void
    {
        $repo = new InMemoryBucketRepository();
        $db = $this->database($calls);
        $service = new ThrottlerService(true, $repo, $db, static fn(): int => 1000);

        $remaining = $service->throttle(['ip' => '127.0.0.1', 'action' => 'login'], 2, 60, 1, true, 2);

        self::assertSame(2.0, $remaining);
        self::assertCount(1, $repo->buckets);
        $bucket = reset($repo->buckets);
        self::assertInstanceOf(Bucket::class, $bucket);
        self::assertSame(2 * 30, $bucket->getTokens(), '2 per 60 s: a token is 30 units, a second adds 1.');
        self::assertSame(1, $repo->saves, 'Only the initial bucket creation should be persisted.');
        // A new key costs one empty transaction: the row is created after it, never inside.
        self::assertSame(2, $calls['commit']);
    }

    public function test_cost_above_capacity_throws_with_wait_time_without_negative_tokens(): void
    {
        $repo = new InMemoryBucketRepository();
        $db = $this->database($calls);
        $service = new ThrottlerService(true, $repo, $db, static fn(): int => 1000);

        try {
            $service->throttle(['user' => 42, 'action' => 'verify'], 2, 60, 1, false, 3);
            self::fail('Expected request above bucket capacity to be rejected.');
        } catch (TooManyRequestsException $e) {
            self::assertGreaterThan(0, $e->getEstimatedWaitingTime());
        }

        $bucket = reset($repo->buckets);
        self::assertInstanceOf(Bucket::class, $bucket);
        self::assertSame(2 * 30, $bucket->getTokens());
        self::assertSame(2, $calls['commit']);
        self::assertSame(0, $calls['rollback']);
    }

    public function test_refused_requests_do_not_hold_the_bucket_empty(): void
    {
        $repo = new InMemoryBucketRepository();
        $now = 1000;
        $service = new ThrottlerService(true, $repo, $this->database($calls), static function () use (&$now): int {
            return $now;
        });
        $criteria = ['user' => 7, 'action' => 'guess'];

        for ($i = 0; $i < 10; $i++) {
            $service->throttle($criteria, 10, 900, 1);
        }

        $refused = 0;
        for ($i = 0; $i < 8; $i++) {
            $now += 10;
            try {
                $service->throttle($criteria, 10, 900, 1);
            } catch (TooManyRequestsException) {
                $refused++;
            }
        }

        $now += 10;
        self::assertSame(8, $refused);
        self::assertSame(0.0, $service->throttle($criteria, 10, 900, 1));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function limits(): iterable
    {
        yield '10 per 900 s' => [10, 900, 1];
        yield '20 per 3600 s' => [20, 3600, 1];
        yield '3 per 3600 s' => [3, 3600, 1];
        yield '5 per 300 s, burst 2' => [5, 300, 2];
        yield '5 per 60 s' => [5, 60, 1];
        yield '7 per 60 s' => [7, 60, 1];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('limits')]
    public function test_polling_every_second_refills_on_schedule(int $supply, int $interval, int $burst): void
    {
        $repo = new InMemoryBucketRepository();
        $now = 1000;
        $service = new ThrottlerService(true, $repo, $this->database($calls), static function () use (&$now): int {
            return $now;
        });
        $criteria = ['user' => 7, 'action' => 'poll'];
        $accepted = 0;
        $refused = 0;

        for ($second = 0; $second <= ( $interval * 3 ); $second++, $now++) {
            try {
                $service->throttle($criteria, $supply, $interval, $burst);
                $accepted++;
            } catch (TooManyRequestsException) {
                $refused++;
            }
        }

        self::assertGreaterThan(0, $refused);

        self::assertSame(( $supply * $burst ) + ( $supply * 3 ), $accepted);
    }

    public function test_a_daily_limit_stays_within_a_32_bit_column(): void
    {
        $repo = new InMemoryBucketRepository();
        $service = new ThrottlerService(true, $repo, $this->database($calls), static fn(): int => 1000);

        $service->throttle(['extapi', 'daily'], 90000, 86400);

        $bucket = reset($repo->buckets);
        self::assertInstanceOf(Bucket::class, $bucket);
        self::assertSame(( 90000 - 1 ) * 24, $bucket->getTokens());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function dailyLimits(): iterable
    {
        yield '24 857 a day' => [24857];
        yield '25 001 a day' => [25001];
        yield '100 000 a day' => [100000];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dailyLimits')]
    public function test_a_large_daily_limit_fits_the_column_and_refills_exactly(int $supply): void
    {
        $repo = new InMemoryBucketRepository();
        $now = 1000;
        $service = new ThrottlerService(true, $repo, $this->database($calls), static function () use (&$now): int {
            return $now;
        });
        $criteria = ['user' => 7, 'action' => 'visits'];
        $accepted = 0;
        $elapsed = 0;

        // Every poll takes all whole tokens there are, so no refill is left unread between polls.
        for (; $elapsed <= ( 86400 * 3 ); $elapsed += 1000, $now += 1000) {
            $balance = (int) $service->throttle($criteria, $supply, 86400, simulated: true);
            $bucket = reset($repo->buckets);
            self::assertInstanceOf(Bucket::class, $bucket);
            self::assertLessThanOrEqual(2_147_483_647, $bucket->getTokens());

            if ($balance > 0) {
                $service->throttle($criteria, $supply, 86400, cost: $balance);
                $accepted += $balance;
            }

            try {
                $service->throttle($criteria, $supply, 86400);
                self::fail('The bucket was drained.');
            } catch (TooManyRequestsException $e) {
                self::assertGreaterThan(0, $e->getEstimatedWaitingTime());
            }
        }

        self::assertSame($supply + intdiv($supply * ( $elapsed - 1000 ), 86400), $accepted);
    }

    public function test_a_changed_limit_does_not_read_the_old_bucket_in_its_scale(): void
    {
        $repo = new InMemoryBucketRepository();
        $service = new ThrottlerService(true, $repo, $this->database($calls), static fn(): int => 1000);

        self::assertSame(199.0, $service->throttle(['visits'], 200, 86400));
        self::assertSame(200.0, $service->throttle(['visits'], 201, 86400));
        self::assertCount(2, $repo->buckets);
    }

    public function test_an_earlier_clock_reading_never_winds_the_bucket_back(): void
    {
        $repo = new InMemoryBucketRepository();
        $now = 100;
        $service = new ThrottlerService(true, $repo, $this->database($calls), static function () use (&$now): int {
            return $now;
        });
        $criteria = ['user' => 7, 'action' => 'race'];

        for ($i = 0; $i < 5; $i++) {
            $service->throttle($criteria, 5, 60);
        }

        $accepted = 0;
        for ($i = 0; $i < 24; $i++) {
            $now = 101 - ( $i % 2 );
            try {
                $service->throttle($criteria, 5, 60);
                $accepted++;
            } catch (TooManyRequestsException) {
                continue;
            }
        }

        self::assertSame(0, $accepted, 'One second of 5 per 60 s is 1/12 of a token.');
        $bucket = reset($repo->buckets);
        self::assertInstanceOf(Bucket::class, $bucket);
        self::assertSame(101, $bucket->getReplenishedAt());
        self::assertSame(1, $bucket->getTokens());
    }

    public function test_repository_failure_rolls_back_transaction(): void
    {
        $repo = new InMemoryBucketRepository();
        $repo->throwOnSave = true;
        $db = $this->database($calls);
        $service = new ThrottlerService(true, $repo, $db, static fn(): int => 1000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('save failed');

        try {
            $service->throttle(['ip' => '127.0.0.1'], 1, 60);
        } finally {
            self::assertSame(2, $calls['begin']);
            self::assertSame(1, $calls['commit']);
            self::assertSame(1, $calls['rollback']);
        }
    }

    /**
     * @param array<string, int> $calls
     */
    private function database(?array &$calls): DatabaseInterface
    {
        $calls = ['begin' => 0, 'commit' => 0, 'rollback' => 0];
        $db = $this->createStub(DatabaseInterface::class);
        foreach (array_keys($calls) as $method) {
            $db->method($method)->willReturnCallback(static function () use (&$calls, $method): bool {
                $calls[$method]++;

                return true;
            });
        }

        return $db;
    }
}

final class InMemoryBucketRepository extends BucketRepository
{
    /**
     * @var array<string, Bucket>
     */
    public array $buckets = [];

    public int $saves = 0;

    public bool $throwOnSave = false;

    public function __construct()
    {
    }

    public function findById(string $id): ?Bucket
    {
        return $this->buckets[$id] ?? null;
    }

    public function findByIdForUpdate(string $id): ?Bucket
    {
        // No row to lock in memory: the locking read is a plain read.
        return $this->findById($id);
    }

    public function create(string $id, int $tokens, int $replenishedAt): bool
    {
        $this->buckets[$id] ??= (new Bucket())
            ->setId($id)
            ->setTokens($tokens)
            ->setReplenishedAt($replenishedAt);
        $this->saves++;

        return true;
    }

    public function save(Bucket $bucket): void
    {
        if ($this->throwOnSave) {
            throw new RuntimeException('save failed');
        }

        $this->buckets[$bucket->getId()] = $bucket;
        $this->saves++;
    }
}
