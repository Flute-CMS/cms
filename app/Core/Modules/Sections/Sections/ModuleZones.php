<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

/**
 * Zones above and below a page that is not a Studio page. Any feature owning such a page
 * registers itself from its boot(); the core keeps no list of owners.
 */
final class ModuleZones
{
    public const ABOVE = 'above';

    public const BELOW = 'below';

    public const SLOTS = [self::ABOVE, self::BELOW];

    /** @var array<string, string> owner => i18n key of its label */
    private static array $owners = [];

    public static function register(string $owner, string $labelKey, ?ZoneRegistry $zones = null): void
    {
        if (preg_match('/^[a-z0-9]+$/', $owner) !== 1) {
            throw new \InvalidArgumentException(
                "Invalid zone owner '{$owner}' (expected lowercase letters and digits)",
            );
        }

        self::$owners[$owner] = $labelKey;
        $zones ??= app(ZoneRegistry::class);

        foreach (self::SLOTS as $slot) {
            $zones->register($owner . '.' . $slot, 'sections.zones.slots.' . $slot, $owner);
        }
    }

    /**
     * A zone stored before its owner registered itself keeps rendering: the owner is taken
     * from the stored key and shown under the fallback label until its module names it.
     *
     * @param iterable<mixed> $storedKeys keys of saved zones
     */
    public static function adopt(iterable $storedKeys, ZoneRegistry $zones): void
    {
        foreach ($storedKeys as $key) {
            [$owner, $slot] = array_pad(explode('.', (string) $key, 2), 2, '');

            if (
                !isset(self::$owners[$owner])
                && in_array($slot, self::SLOTS, true)
                && preg_match('/^[a-z0-9]+$/', $owner) === 1
            ) {
                self::register($owner, self::fallbackLabel($owner), $zones);
            }
        }
    }

    public static function fallbackLabel(string $owner): string
    {
        return 'sections.zones.owners.' . $owner;
    }

    public static function has(string $owner): bool
    {
        return isset(self::$owners[$owner]);
    }

    /** I18n key of the owner's label; '' for an owner nobody registered. */
    public static function label(string $owner): string
    {
        return self::$owners[$owner] ?? '';
    }

    /** @return list<string> */
    public static function keys(): array
    {
        $out = [];

        foreach (array_keys(self::$owners) as $owner) {
            foreach (self::SLOTS as $slot) {
                $out[] = $owner . '.' . $slot;
            }
        }

        return $out;
    }

    public static function owner(string $key): ?string
    {
        [$owner, $slot] = array_pad(explode('.', $key, 2), 2, '');

        return isset(self::$owners[$owner]) && in_array($slot, self::SLOTS, true) ? $owner : null;
    }

    public static function ownerLabel(string $key): string
    {
        $owner = self::owner($key);

        return $owner === null ? '' : self::$owners[$owner];
    }
}
