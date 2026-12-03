<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

final class VisibilityGate
{
    public const AUTH = ['all', 'guest', 'auth'];

    public const DEVICES = ['all', 'mobile', 'tablet', 'desktop'];

    public const BYPASS = 'admin.boss';

    public static function gated(mixed $rules, ?VisibilityActor $actor = null): bool
    {
        if (!is_array($rules) || $rules === []) {
            return false;
        }

        $actor ??= VisibilityActor::current();

        return (
            self::byPermissions($rules['permissions'] ?? null, $actor)
            || self::byAuth($rules['auth'] ?? null, $actor)
            || self::byRoles($rules['roles'] ?? null, $actor)
            || self::byDevice($rules['device'] ?? null, $actor)
            || self::byWindow($rules['from'] ?? null, $rules['to'] ?? null, $actor)
        );
    }

    /** Canonical stored shape of a block's visibility rules; unknown values fall back to "everyone". */
    public static function normalize(mixed $raw): array
    {
        $rules = is_array($raw) ? $raw : [];

        $roles = array_map(
            intval(...),
            array_filter(
                is_array($rules['roles'] ?? null) ? $rules['roles'] : [],
                static fn(mixed $role): bool => (
                    is_int($role)
                    || is_string($role)
                    && preg_match('/^\d{1,10}$/', $role) === 1
                ),
            ),
        );

        return [
            'auth' => self::pick($rules['auth'] ?? null, self::AUTH),
            'roles' => array_values(array_unique($roles)),
            'device' => self::pick($rules['device'] ?? null, self::DEVICES),
            'from' => self::stamp($rules['from'] ?? null),
            'to' => self::stamp($rules['to'] ?? null),
        ];
    }

    private static function byPermissions(mixed $permissions, VisibilityActor $actor): bool
    {
        if (!is_array($permissions) || $permissions === [] || $actor->can(self::BYPASS)) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (is_string($permission) && $permission !== '' && $actor->can($permission)) {
                return false;
            }
        }

        return true;
    }

    private static function byAuth(mixed $auth, VisibilityActor $actor): bool
    {
        if ($auth === 'auth') {
            return !$actor->loggedIn;
        }

        return $auth === 'guest' && $actor->loggedIn;
    }

    private static function byRoles(mixed $roles, VisibilityActor $actor): bool
    {
        if (!is_array($roles) || $roles === []) {
            return false;
        }

        $wanted = [];
        foreach ($roles as $role) {
            if (is_int($role) || is_string($role) && $role !== '') {
                $wanted[] = (int) $role;
            }
        }

        if ($wanted === []) {
            return false;
        }

        foreach ($actor->roles as $role) {
            if (in_array((int) $role, $wanted, true)) {
                return false;
            }
        }

        return true;
    }

    private static function byDevice(mixed $device, VisibilityActor $actor): bool
    {
        if (!is_string($device) || $device === 'all' || !in_array($device, self::DEVICES, true)) {
            return false;
        }

        return $device !== $actor->device;
    }

    private static function byWindow(mixed $from, mixed $to, VisibilityActor $actor): bool
    {
        $now = $actor->at();
        $start = self::moment($from);
        $end = self::moment($to);

        return $start !== null && $now < $start || $end !== null && $now > $end;
    }

    private static function moment(mixed $raw): ?\DateTimeImmutable
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable(trim($raw));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function pick(mixed $value, array $options): string
    {
        return is_string($value) && in_array($value, $options, true) ? $value : 'all';
    }

    private static function stamp(mixed $raw): ?string
    {
        if (!is_string($raw) || mb_strlen($raw) > 40) {
            return null;
        }

        return self::moment($raw) === null ? null : trim($raw);
    }
}
