<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\User;

/**
 * Gate for avatar-frame and profile-effect cosmetics: site-wide enablement and the roles allowed to equip them, from the cosmetics config.
 */
final class CosmeticsService
{
    public static function framesEnabled(): bool
    {
        return self::flag('cosmetics.frames_enabled', true);
    }

    public static function effectsEnabled(): bool
    {
        return self::flag('cosmetics.effects_enabled', true);
    }

    public static function colorsEnabled(): bool
    {
        return self::flag('cosmetics.colors_enabled', true);
    }

    public static function anyEnabled(): bool
    {
        return self::framesEnabled() || self::effectsEnabled() || self::colorsEnabled();
    }

    /** @return list<int> role ids allowed to equip cosmetics; empty means everyone */
    public static function allowedRoleIds(): array
    {
        $roles = config('cosmetics.allowed_roles', []);

        // Admin multiselect has historically saved nested junk like [['']] when
        // "empty" — flatten and keep only positive integer ids. Nested arrays
        // cast to (int) become 1 in PHP, which silently locked everyone out.
        $flat = self::flattenRoleValues($roles);

        $ids = [];
        foreach ($flat as $role) {
            if (!is_scalar($role)) {
                continue;
            }

            $raw = trim((string) $role);
            if ($raw === '' || preg_match('/^[1-9][0-9]*$/', $raw) !== 1) {
                continue;
            }

            $ids[] = (int) $raw;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<mixed>
     */
    private static function flattenRoleValues(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if (!is_array($value)) {
            return [$value];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                foreach (self::flattenRoleValues($item) as $nested) {
                    $out[] = $nested;
                }
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Whether the given user may open the cosmetics picker and equip. An empty
     * allow-list means everyone; otherwise the user must hold one of the roles.
     */
    public static function userCanEquip(?User $user): bool
    {
        if (!$user instanceof User) {
            return false;
        }

        if (!self::anyEnabled()) {
            return false;
        }

        $allowed = self::allowedRoleIds();

        // Empty / only-invalid ids → unrestricted (matches admin help text).
        if ($allowed === []) {
            return true;
        }

        foreach ($user->roles as $role) {
            $id = is_object($role) ? (int) ( $role->id ?? 0 ) : (int) $role;
            if ($id > 0 && in_array($id, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize config booleans that may arrive as "0"/"1"/0/1 from the admin UI.
     */
    public static function flag(string $key, bool $default = true): bool
    {
        $value = config($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value !== 0;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'off', 'no', ''], true)) {
                return false;
            }
        }

        return (bool) $value;
    }
}
