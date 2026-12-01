<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\StaffMetric;
use RuntimeException;

/**
 * A staff metric whose values a test sets by hand, one server's own under `<key>#<server>` when set;
 * `broken` throws as a failing owner would.
 */
final class FakeMetric implements StaffMetric
{
    /** @var array<string, array<int, int>> metric => account => value */
    public static array $values = [];

    /** @var array<string, int> metric => reads */
    public static array $reads = [];

    public function __construct(
        private readonly string $key,
        private readonly string $unit = self::COUNT,
        private readonly bool $broken = false,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->key;
    }

    public function unit(): string
    {
        return $this->unit;
    }

    public function values(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to, ?array $serverIds): ?array
    {
        if ($this->broken) {
            throw new RuntimeException('the owner is down');
        }
        self::$reads[$this->key] = ( self::$reads[$this->key] ?? 0 ) + 1;

        $own = $serverIds !== null && count($serverIds) === 1 ? $this->key . '#' . $serverIds[0] : null;

        return array_intersect_key(self::$values[$own] ?? self::$values[$this->key] ?? [], array_flip($userIds));
    }
}
