<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Closure;
use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\Bucket;
use Flute\Core\Database\Repositories\BucketRepository;
use Flute\Core\Exceptions\TooManyRequestsException;
use InvalidArgumentException;
use RuntimeException;

class ThrottlerService
{
    private const MAX_UNITS = 2_147_483_647;

    private bool $throttling;

    /**
     * @var BucketRepository
     */
    private BucketRepository $bucketRepository;

    private ?DatabaseInterface $database;

    private ?Closure $clock;

    public function __construct(
        bool $throttling = true,
        ?BucketRepository $bucketRepository = null,
        ?DatabaseInterface $database = null,
        ?callable $clock = null,
    ) {
        $this->throttling = $throttling;
        $repository = $bucketRepository ?? rep(Bucket::class);
        if (!$repository instanceof BucketRepository) {
            throw new RuntimeException('Bucket repository is not available.');
        }

        $this->bucketRepository = $repository;
        $this->database = $database;
        $this->clock = $clock === null ? null : Closure::fromCallable($clock);
    }

    /**
     * @param array     $criteria     The criteria to identify the request.
     * @param int       $supply       The maximum number of requests allowed in the interval.
     * @param int       $interval     The time interval (in seconds) for which the requests are counted.
     * @param int|null  $rustiness   The maximum number of requests allowed to exceed the supply within the interval.
     * @param bool|null $simulated    Flag to indicate whether to simulate the request without actually decrementing tokens.
     * @param int|null  $cost         The number of tokens required for the request.
     * @param bool|null $force        Flag to force the request without considering throttling rules.
     *
     * @throws TooManyRequestsException  When the request exceeds the allowed rate limit.
     * @return float  The remaining number of tokens after the request is throttled.
     */
    public function throttle(
        array $criteria,
        int $supply,
        int $interval,
        ?int $rustiness = null,
        ?bool $simulated = null,
        ?int $cost = null,
        ?bool $force = null,
    ): float {
        $this->assertValidInput($criteria, $supply, $interval, $rustiness, $cost);

        $force = $force !== null && (bool) $force;

        if (!$this->throttling && !$force) {
            return $supply;
        }

        $rustiness = $rustiness !== null ? (int) $rustiness : 1;
        $simulated = $simulated !== null && (bool) $simulated;
        $cost = $cost !== null ? (int) $cost : 1;
        $capacity = $this->calculateCapacity($supply, $rustiness);
        [$unitsPerToken, $unitsPerStep, $secondsPerStep] = $this->scale($supply, $interval, $capacity);
        // The scale is part of what a stored count means, so a changed limit starts a bucket of its own.
        $key = $this->generateKey($criteria, $unitsPerToken);

        $attempt = fn(bool $lock): ?array => $this->attempt(
            $key,
            $cost * $unitsPerToken,
            $capacity * $unitsPerToken,
            $unitsPerStep,
            $secondsPerStep,
            2 * $rustiness * $interval,
            $simulated,
            $lock,
        );

        $result = $attempt(!$simulated);

        if ($result === null) {
            // First request on this key. Several of them inserting the row inside the
            // transaction that found it missing end with that transaction rolled back
            // by the database, so the row is created after it has ended and read again
            // — under a lock, which sees it whatever snapshot an outer transaction holds.
            $this->bucketRepository->create($key, $capacity * $unitsPerToken, $this->now());
            $result = $attempt(true) ?? throw new RuntimeException('Throttle bucket is not available.');
        }

        [$accepted, $units, $sinceStep] = $result;
        $tokens = intdiv($units, $unitsPerToken);

        if ($accepted) {
            return $tokens;
        }
        $unitsMissing = max(0, ( $cost * $unitsPerToken ) - $units);
        $steps = intdiv($unitsMissing + $unitsPerStep - 1, $unitsPerStep);

        throw new TooManyRequestsException('', max(1, ( $steps * $secondsPerStep ) - $sinceStep));
    }

    /**
     * Whole units a token is counted in, and the units every step of whole seconds adds, so that refill
     * is exact however often the key is polled. A token is interval/gcd units and a second adds
     * supply/gcd of them; when a full bucket would not fit a signed 32-bit column, a token is cut to
     * the largest divisor of that which fits, and the same units arrive once per that many seconds.
     *
     * @return array{0: int, 1: int, 2: int} units per token, units per step, seconds per step
     */
    private function scale(int $supply, int $interval, int $capacity): array
    {
        $g = $this->gcd($supply, $interval);
        $exact = intdiv($interval, $g);
        $fits = intdiv(self::MAX_UNITS, $capacity);
        if ($fits < 1) {
            throw new InvalidArgumentException('Throttle supply and rustiness are too large.');
        }

        $secondsPerStep = intdiv($exact + $fits - 1, $fits);
        while (( $exact % $secondsPerStep ) !== 0) {
            $secondsPerStep++;
        }

        return [intdiv($exact, $secondsPerStep), intdiv($supply, $g), $secondsPerStep];
    }

    /**
     * One pass over the bucket in its own transaction; null when the key has no row yet.
     * The clock is read once the row is held and never runs behind the stored refill time.
     *
     * @return array{0: bool, 1: int, 2: int}|null whether the request was accepted, the units left
     *                                             and the seconds already counted towards the next step
     */
    private function attempt(
        string $key,
        int $cost,
        int $capacity,
        int $unitsPerStep,
        int $secondsPerStep,
        int $lifetime,
        bool $simulated,
        bool $lock,
    ): ?array {
        $database = $this->database ?? db();
        $database->begin();

        try {
            // Lock the row for the real (non-simulated) path so two concurrent
            // requests on the same key can't both read the same token count and
            // lose one decrement (lost update).
            $bucket = $lock
                ? $this->bucketRepository->findByIdForUpdate($key)
                : $this->bucketRepository->findById($key);
            $units = 0;
            $sinceStep = 0;
            $accepted = false;

            if ($bucket !== null) {
                $now = max($this->now(), $bucket->getReplenishedAt());
                $steps = intdiv($now - $bucket->getReplenishedAt(), $secondsPerStep);
                $replenishedAt = $bucket->getReplenishedAt() + ( $steps * $secondsPerStep );
                $sinceStep = $now - $replenishedAt;
                $units = min($capacity, $bucket->getTokens() + ( $steps * $unitsPerStep ));
                $accepted = $units >= $cost;

                if (!$simulated) {
                    $units = $accepted ? $units - $cost : $units;
                    $bucket->setTokens($units);
                    $bucket->setReplenishedAt($replenishedAt);
                    $bucket->setExpiresAt($now + $lifetime);
                    $this->storeBucket($bucket);
                }
            }

            $database->commit();
        } catch (\Throwable $e) {
            $database->rollback();

            throw $e;
        }

        return $bucket === null ? null : [$accepted, $units, $sinceStep];
    }

    /**
     * @param array $criteria  The criteria to identify the request.
     *
     * @return string  The generated unique key.
     */
    private function generateKey(array $criteria, int $unitsPerToken): string
    {
        return base64_encode(hash('sha256', "units\n{$unitsPerToken}\n" . implode("\n", $criteria), true));
    }

    private function assertValidInput(
        array $criteria,
        int $supply,
        int $interval,
        ?int $rustiness,
        ?int $cost,
    ): void {
        if ($criteria === []) {
            throw new InvalidArgumentException('Throttle criteria must not be empty.');
        }

        foreach ($criteria as $criterion) {
            if (!is_scalar($criterion) && $criterion !== null) {
                throw new InvalidArgumentException('Throttle criteria must contain only scalar values.');
            }
        }

        if ($supply <= 0) {
            throw new InvalidArgumentException('Throttle supply must be greater than zero.');
        }

        if ($interval <= 0) {
            throw new InvalidArgumentException('Throttle interval must be greater than zero.');
        }

        if ($rustiness !== null && $rustiness <= 0) {
            throw new InvalidArgumentException('Throttle rustiness must be greater than zero.');
        }

        if ($cost !== null && $cost <= 0) {
            throw new InvalidArgumentException('Throttle cost must be greater than zero.');
        }
    }

    private function now(): int
    {
        if ($this->clock !== null) {
            return (int) call_user_func($this->clock);
        }

        return time();
    }

    /**
     * @param int $supply      The maximum number of requests allowed in the interval.
     * @param int $rustiness  The maximum number of requests allowed to exceed the supply within the interval.
     *
     * @return int  The calculated capacity of the bucket.
     */
    private function calculateCapacity(int $supply, int $rustiness): int
    {
        return $rustiness * $supply;
    }

    private function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }

    /**
     * Store the bucket.
     *
     * @param Bucket $bucket  The bucket to store.
     */
    private function storeBucket(Bucket $bucket): void
    {
        $this->bucketRepository->save($bucket);
    }
}
