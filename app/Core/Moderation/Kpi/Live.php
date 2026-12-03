<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DateTimeImmutable;

/**
 * The period running now, counted on the fly for the profile card, the player tab and the dashboard.
 * Kept for a while: any recount, close or norm change makes every kept copy stale at once.
 */
final class Live
{
    private const GENERATION = 'staff_kpi.live.generation';

    public function __construct(
        private readonly Calculator $calculator,
    ) {
    }

    public static function forget(): void
    {
        cache()->set(self::GENERATION, bin2hex(random_bytes(4)));
    }

    /** @return array<string, mixed>|null the account's row of the running period over every server; null = not staff */
    public function of(int $userId): ?array
    {
        return (
            $this->team(false)[$userId] ?? $this->remember('u' . $userId, fn(): array => $this->now([$userId]))[$userId]
            ?? null
        );
    }

    /**
     * @param bool $whole false = only what is kept already (no count for the whole roster)
     * @return array<int, array<string, mixed>> by account
     */
    public function team(bool $whole = true): array
    {
        if (!$whole) {
            return (array) cache()->get($this->key('team'), []);
        }

        return $this->remember('team', fn(): array => $this->now(null));
    }

    /** @param list<int>|null $only */
    private function now(?array $only): array
    {
        [$first, $last] = Periods::window();
        [$from, $to] = Periods::bounds($first, $last);
        $now = new DateTimeImmutable();

        return $this->calculator->overall($from, $to < $now ? $to : $now, $only);
    }

    private function remember(string $what, callable $count): array
    {
        $ttl = Settings::int('cache_seconds', 300, 0, 86400);
        if ($ttl === 0) {
            return $count();
        }

        return (array) cache()->callback($this->key($what), $count, $ttl);
    }

    private function key(string $what): string
    {
        return (
            'staff_kpi.live.'
            . (string) cache()->get(self::GENERATION, '0')
            . '.'
            . implode('|', Periods::window())
            . '.'
            . $what
        );
    }
}
