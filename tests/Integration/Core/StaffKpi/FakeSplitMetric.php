<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\SplitSiteWideMetric;

/** A metric with server work under its key and work bound to no server under `<key>@site` in {@see FakeMetric::$values}. */
final class FakeSplitMetric implements SplitSiteWideMetric
{
    public function __construct(
        private readonly string $key,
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
        return self::COUNT;
    }

    public function values(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to, ?array $serverIds): array
    {
        $server = array_intersect_key(FakeMetric::$values[$this->key] ?? [], array_flip($userIds));
        if ($serverIds !== null) {
            return $server;
        }
        foreach ($this->siteWideValues($userIds, $from, $to) as $userId => $n) {
            $server[$userId] = ( $server[$userId] ?? 0 ) + $n;
        }

        return $server;
    }

    public function siteWideValues(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return array_intersect_key(FakeMetric::$values[$this->key . '@site'] ?? [], array_flip($userIds));
    }
}
