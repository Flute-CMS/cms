<?php

declare(strict_types = 1);

namespace Flute\Core\Api\OAuth;

use Flute\Core\Database\Entities\User;

/**
 * OIDC scope vocabulary: `openid` marks an OIDC request; `profile` and `email` gate the userinfo claims.
 */
final class OAuthScopes
{
    public const OPENID = 'openid';

    public const PROFILE = 'profile';

    public const EMAIL = 'email';

    /** @return array<string, string> scope => description */
    public const CATALOGUE = [
        self::OPENID => 'Sign you in',
        self::PROFILE => 'Read your public profile (name, avatar)',
        self::EMAIL => 'Read your email address',
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::CATALOGUE);
    }

    /**
     * Keep only known scopes, deduped.
     *
     * @param list<string> $requested
     * @return list<string>
     */
    public static function sanitize(array $requested): array
    {
        $known = self::all();

        return array_values(array_unique(array_filter(
            array_map(static fn($s): string => is_string($s) ? trim($s) : '', $requested),
            static fn(string $s): bool => in_array($s, $known, true),
        )));
    }

    /**
     * Build the OIDC userinfo claims a token's granted scopes unlock. `sub` is
     * always present; `profile` and `email` add their fields.
     *
     * @param list<string> $grantedScopes
     * @return array<string, mixed>
     */
    public static function claims(User $user, array $grantedScopes): array
    {
        $claims = ['sub' => (string) $user->id];

        if (in_array(self::PROFILE, $grantedScopes, true)) {
            $claims['name'] = $user->name;
            $claims['preferred_username'] = $user->login;
            $claims['picture'] = $user->getAvatarUrl();
        }

        if (in_array(self::EMAIL, $grantedScopes, true)) {
            $claims['email'] = $user->email;
            $claims['email_verified'] = $user->verified;
        }

        return $claims;
    }
}
