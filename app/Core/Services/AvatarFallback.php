<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Contracts\UserAvatarProviderInterface;
use Flute\Core\Database\Entities\User;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/** Resolves `SurfaceKeys::USER_AVATAR` providers for users still on the default avatar. */
final class AvatarFallback
{
    /** @var list<UserAvatarProviderInterface>|null */
    private static ?array $providers = null;

    public static function for(User $user): ?string
    {
        if (!isset($user->id)) {
            return null;
        }

        try {
            if (self::$providers === null) {
                $registry = app(SurfaceRegistry::class);
                self::$providers = $registry instanceof SurfaceRegistry
                    ? $registry->providersAs(SurfaceKeys::USER_AVATAR, UserAvatarProviderInterface::class)
                    : [];
            }

            foreach (self::$providers as $provider) {
                $url = $provider->avatarUrl($user);
                if ($url !== null && $url !== '') {
                    return $url;
                }
            }
        } catch (Throwable $e) {
            logs()->warning('avatar.fallback_failed: ' . $e->getMessage());
        }

        return null;
    }

    /** Tests only. */
    public static function reset(): void
    {
        self::$providers = null;
    }
}
