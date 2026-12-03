<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Concerns;

use Throwable;

/** Hourly answer counts of ExternalApi by outcome; the host provides cache() and now(). */
trait CountsOutcomes
{
    private const OUTCOMES = ['cached', 'fetched', 'stale', 'missing', 'unavailable'];

    private const STATS_FLUSH_EVERY = 50;

    /** @var array<string, array<string, int>> */
    private array $pending = [];

    private int $pendingCount = 0;

    private bool $flushOnShutdown = false;

    /**
     * Answers of the current hour by outcome: cached, fetched, stale, missing, unavailable.
     *
     * @return array<string, int>
     */
    public function stats(string $service): array
    {
        $stored = $this->cache()->get("extapi.{$service}.stats");
        $counts = is_array($stored) && ( $stored['hour'] ?? null ) === intdiv($this->now(), 3600)
            ? $stored['counts']
            : [];

        return array_merge(array_fill_keys(self::OUTCOMES, 0), $counts);
    }

    public function flushStats(): void
    {
        $hour = intdiv($this->now(), 3600);

        foreach ($this->pending as $service => $counts) {
            try {
                $stored = $this->cache()->get("extapi.{$service}.stats");
                $total = is_array($stored) && ( $stored['hour'] ?? null ) === $hour ? $stored['counts'] : [];

                foreach ($counts as $outcome => $n) {
                    $total[$outcome] = ( $total[$outcome] ?? 0 ) + $n;
                }

                // ponytail: read-modify-write, concurrent requests may lose a few counts; a real counter when metrics land.
                $this->cache()->set("extapi.{$service}.stats", ['hour' => $hour, 'counts' => $total], 7200);
            } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
                // Diagnostics must never break the answer they describe.
            }
        }

        $this->pending = [];
        $this->pendingCount = 0;
    }

    private function count(string $service, string $outcome): void
    {
        $this->pending[$service][$outcome] = ( $this->pending[$service][$outcome] ?? 0 ) + 1;

        if (!$this->flushOnShutdown) {
            $this->flushOnShutdown = true;
            register_shutdown_function([$this, 'flushStats']);
        }

        if (++$this->pendingCount >= self::STATS_FLUSH_EVERY) {
            $this->flushStats();
        }
    }
}
