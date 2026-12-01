<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;

/**
 * The authenticated owner's own profile for the auth API, not the admin view of any user.
 * Credentials and PII beyond the owner's email are never emitted; balance is opt-in.
 */
final class UserProfilePresenter
{
    /** @return array<string, mixed> */
    public static function present(User $user, bool $includeBalance = false, bool $includeEmail = false): array
    {
        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'login' => $user->login,
            'uri' => $user->uri,
            'avatar' => $user->getAvatarUrl(),
            'banner' => $user->banner,
            'verified' => $user->verified,
            'url' => self::safeUrl($user),
            'roles' => self::roles($user),
        ];

        if ($includeEmail) {
            $data['email'] = $user->email;
        }

        if ($includeBalance) {
            $data['balance'] = $user->balance;
        }

        return $data;
    }

    /** @return list<array{id: int, name: string, primary: bool}> */
    private static function roles(User $user): array
    {
        $primary = null;
        try {
            $primary = $user->getPrimaryRole();
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no primary role marks none as primary.
        }

        $roles = [];
        foreach ($user->roles as $role) {
            if (!$role instanceof Role) {
                continue;
            }

            $roles[] = [
                'id' => $role->id,
                'name' => $role->name,
                'primary' => $primary instanceof Role && $primary->id === $role->id,
            ];
        }

        return $roles;
    }

    private static function safeUrl(User $user): ?string
    {
        try {
            return $user->getUrl();
        } catch (\Throwable) {
            return null;
        }
    }
}
