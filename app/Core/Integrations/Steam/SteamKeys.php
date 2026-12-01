<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Steam;

use Closure;
use Flute\Core\Cache\Contracts\CacheInterface;

/**
 * The site's Steam Web API keys: the main one first, then the reserve ones. A key Steam refused (401/403) or
 * limited (429) rests for a while and the next one takes the requests; with a single key nothing changes.
 * Cache entries are named by a hash of the key, never the key itself.
 */
final class SteamKeys
{
    public const REJECTED = 'rejected';

    public const LIMITED = 'limited';

    private const REST = [self::REJECTED => 3600, self::LIMITED => 900];

    /** How long one good answer vouches for a key when Steam's 401/403 could also mean a hidden profile. */
    private const PROOF_TTL = 600;

    /**
     * @param Closure(): list<string> $keys read on every call, so a saved setting applies at once
     * @param ?Closure(): int $clock
     */
    public function __construct(
        private readonly Closure $keys,
        private readonly ?CacheInterface $cache = null,
        private readonly ?Closure $clock = null,
    ) {
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn(mixed $key): string => trim((string) $key), ( $this->keys )()),
            static fn(string $key): bool => $key !== '',
        )));
    }

    /** The key for the next request; '' = none set. When all rest, the one back soonest. */
    public function current(): string
    {
        $soonest = '';
        $soonestAt = PHP_INT_MAX;
        foreach ($this->all() as $key) {
            $until = $this->rest($key)['until'] ?? 0;
            if ($until <= $this->now()) {
                return $key;
            }
            if ($until < $soonestAt) {
                [$soonest, $soonestAt] = [$key, $until];
            }
        }

        return $soonest;
    }

    /**
     * Read one answer of Steam to a request made with the key. Steam refuses a bad key with 401/403 and hides a
     * friend or group list with the same statuses: there they mean "hidden" only while the key was lately seen
     * working.
     *
     * @param bool $mayHide the method answers a hidden profile with 401/403
     * @return ?string null = read the status as usual, else the request fails with this reason
     */
    public function judge(string $key, int $status, bool $mayHide): ?string
    {
        if ($key === '') {
            return null;
        }
        if ($status >= 200 && $status < 300) {
            $this->prove($key);

            return null;
        }
        if ($status === 429) {
            $this->refuse($key, self::LIMITED);

            return null;
        }
        if ($status !== 401 && $status !== 403) {
            return null;
        }
        if ($mayHide) {
            return match (true) {
                $this->isProven($key) => null,
                $this->isRejected($key) => 'key_rejected',
                default => 'key_unverified',
            };
        }
        $this->refuse($key, self::REJECTED);

        return 'key_rejected';
    }

    /** @param self::REJECTED|self::LIMITED $reason */
    private function refuse(string $key, string $reason): void
    {
        $until = $this->now() + self::REST[$reason];
        $this->cache()->set($this->name('rest', $key), ['until' => $until, 'reason' => $reason], self::REST[$reason]);
    }

    private function prove(string $key): void
    {
        $this->cache()->set($this->name('proof', $key), $this->now(), self::PROOF_TTL);
        $this->cache()->delete($this->name('rest', $key));
    }

    private function isProven(string $key): bool
    {
        $at = $this->cache()->get($this->name('proof', $key));

        return is_int($at) && ( $this->now() - $at ) < self::PROOF_TTL;
    }

    private function isRejected(string $key): bool
    {
        $rest = $this->rest($key);

        return ( $rest['reason'] ?? null ) === self::REJECTED && $rest['until'] > $this->now();
    }

    /**
     * @return list<array{key: string, hint: string, state: 'working'|'resting'|'unchecked', reason: ?string,
     *     until: ?int, current: bool}>
     */
    public function states(): array
    {
        $current = $this->current();

        return array_map(function (string $key) use ($current): array {
            $rest = $this->rest($key);
            $resting = $rest !== null && $rest['until'] > $this->now();

            return [
                'key' => $key,
                'hint' => '…' . substr($key, -4),
                'state' => $resting ? 'resting' : ( $this->isProven($key) ? 'working' : 'unchecked' ),
                'reason' => $resting ? $rest['reason'] : null,
                'until' => $resting ? $rest['until'] : null,
                'current' => $key === $current,
            ];
        }, $this->all());
    }

    /** @return ?array{until: int, reason: string} */
    private function rest(string $key): ?array
    {
        $rest = $this->cache()->get($this->name('rest', $key));

        return is_array($rest) && is_int($rest['until'] ?? null) && is_string($rest['reason'] ?? null) ? $rest : null;
    }

    private function name(string $what, string $key): string
    {
        return 'steam.key.' . $what . '.' . sha1($key);
    }

    private function cache(): CacheInterface
    {
        return $this->cache ?? cache();
    }

    private function now(): int
    {
        return $this->clock !== null ? ( $this->clock )() : time();
    }
}
