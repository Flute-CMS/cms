<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

/**
 * Reads remembered for one unit of work (a request, a queue job, a scheduled task), so repeated questions cost one query.
 *
 * A writer calls forget() for what it wrote. Inside a transaction nothing is remembered; money or rights are read fresh before a write.
 */
final class RequestMemo
{
    /** @var array<string, array<array-key, mixed>> scope => key => value */
    private static array $values = [];

    /**
     * @template T
     * @param callable(): T $load
     * @return T
     */
    public static function remember(string $scope, int|string $key, callable $load): mixed
    {
        if (self::inTransaction()) {
            return $load();
        }
        if (isset(self::$values[$scope]) && array_key_exists($key, self::$values[$scope])) {
            return self::$values[$scope][$key];
        }

        return self::$values[$scope][$key] = $load();
    }

    /**
     * @template T
     * @param list<int|string> $keys
     * @param callable(list<int|string>): array<array-key, T> $load gets the missing keys, returns what it found by key
     * @param T|null $absent kept for a key the load did not return
     * @return array<int|string, T|null>
     */
    public static function many(string $scope, array $keys, callable $load, mixed $absent = null): array
    {
        if (self::inTransaction()) {
            $found = $load(array_values(array_unique($keys)));
            $out = [];
            foreach ($keys as $key) {
                $out[$key] = array_key_exists($key, $found) ? $found[$key] : $absent;
            }

            return $out;
        }
        $known = self::$values[$scope] ?? [];
        $missing = array_values(array_unique(array_filter(
            $keys,
            static fn($k): bool => !array_key_exists($k, $known),
        )));
        if ($missing !== []) {
            $found = $load($missing);
            foreach ($missing as $key) {
                self::$values[$scope][$key] = array_key_exists($key, $found) ? $found[$key] : $absent;
            }
        }

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = self::$values[$scope][$key];
        }

        return $out;
    }

    public static function forget(string $scope, int|string|null $key = null): void
    {
        if ($key === null) {
            unset(self::$values[$scope]);
        } else {
            unset(self::$values[$scope][$key]);
        }
    }

    public static function flush(): void
    {
        self::$values = [];
    }

    /** What a transaction reads decides its writes: always from the database. */
    private static function inTransaction(): bool
    {
        try {
            return function_exists('db') && db()->getDriver()->getTransactionLevel() > 0;
        } catch (\Throwable) {
            return false;
        }
    }
}
