<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

/**
 * Zones are declared, not invented: Studio shows only registered zones
 * and knows the owner; a typo like `server.above` fails in Studio and
 * section_zone() helper alike.
 */
final class ZoneRegistry
{
    private const KEY_PATTERN = '/^[a-z0-9]+(?:\.[a-z0-9-]+)+$/';

    /** @var array<string, array{label: string, owner: string}> */
    private array $zones = [];

    /** @var null|\Closure(self): void */
    private ?\Closure $late = null;

    /** Zones only storage knows about: declared once, on the first lookup the registered ones cannot answer. */
    public function declareLate(\Closure $declare): void
    {
        $this->late = $declare;
    }

    /**
     * @param string $key format `owner.name` ('servers.above')
     * @param string $label i18n key for the Studio label
     * @param string $owner surface owner ('servers')
     */
    public function register(string $key, string $label, string $owner): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Invalid section zone key '{$key}' (expected 'owner.name')");
        }
        if (isset($this->zones[$key])) {
            return; // re-register is idempotent — first owner wins
        }

        $this->zones[$key] = ['label' => $label, 'owner' => $owner];
    }

    /** Drops the zones of one owner, so it can declare them again (a theme switched or seen in preview). */
    public function forget(string $owner): void
    {
        $this->zones = array_filter($this->zones, static fn(array $zone): bool => $zone['owner'] !== $owner);
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /** @return ?array{label: string, owner: string} */
    public function get(string $key): ?array
    {
        if (!isset($this->zones[$key])) {
            $this->settle();
        }

        return $this->zones[$key] ?? null;
    }

    /** @return array<string, array{label: string, owner: string}> */
    public function all(): array
    {
        $this->settle();

        return $this->zones;
    }

    private function settle(): void
    {
        if ($this->late !== null) {
            $declare = $this->late;
            $this->late = null;
            $declare($this);
        }
    }
}
