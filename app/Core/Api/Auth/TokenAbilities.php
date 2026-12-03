<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use Flute\Core\Database\Entities\PersonalAccessToken;

/**
 * Built-in ability names and the rules for combining ability lists. The vocabulary lives in TokenAbilityRegistry.
 */
final class TokenAbilities
{
    public const PROFILE_READ = 'profile:read';

    public const BALANCE_READ = 'balance:read';

    public const TOKENS_MANAGE = 'tokens:manage';

    /** The built-in abilities seeded into the registry at boot: ability => title. */
    public const CORE = [
        self::PROFILE_READ => 'Read own profile',
        self::BALANCE_READ => 'Read own balance',
        self::TOKENS_MANAGE => 'Manage own API tokens',
    ];

    /** @return list<array{ability: string, title: string}> */
    public static function catalogue(): array
    {
        return app(TokenAbilityRegistry::class)->all();
    }

    /** @return list<string> */
    public static function all(): array
    {
        return app(TokenAbilityRegistry::class)->abilities();
    }

    public static function isValid(string $ability): bool
    {
        return $ability === PersonalAccessToken::ABILITY_ALL || app(TokenAbilityRegistry::class)->has($ability);
    }

    /**
     * Normalise a caller-supplied ability list: keep only known abilities, dedupe,
     * and collapse to ['*'] when the wildcard is present. An empty/invalid list
     * falls back to the configured default so a token is never born powerless.
     *
     * @param mixed $requested
     * @return list<string>
     */
    public static function sanitize(mixed $requested): array
    {
        $clean = self::filterValid($requested);

        return $clean === self::WILDCARD || $clean !== [] ? $clean : self::defaults();
    }

    /**
     * Constrain a requested ability set to a parent token's abilities — a token
     * may never mint a child more powerful than itself.
     *
     * @param list<string> $requested
     * @param list<string> $parent
     * @return list<string>
     */
    public static function intersect(array $requested, array $parent): array
    {
        if (in_array(PersonalAccessToken::ABILITY_ALL, $parent, true)) {
            return $requested;
        }

        if (in_array(PersonalAccessToken::ABILITY_ALL, $requested, true)) {
            return $parent;
        }

        return array_values(array_intersect($requested, $parent));
    }

    /**
     * Abilities a token gets when the caller asked for none. Never the wildcard by
     * default: without an explicit `api.auth.default_abilities` it is every
     * registered ability except the privileged ones (site-wide webhooks).
     *
     * @return list<string>
     */
    public static function defaults(): array
    {
        $clean = self::filterValid(config('api.auth.default_abilities', []));

        if ($clean !== []) {
            return $clean;
        }

        $all = array_values(array_diff(app(TokenAbilityRegistry::class)->implicit(), self::PRIVILEGED));

        return $all !== [] ? $all : array_keys(self::CORE);
    }

    /** Abilities never handed out implicitly — a token must ask for them (or '*'). */
    public const PRIVILEGED = [\Flute\Core\Api\Http\Controllers\WebhookApiController::ABILITY];

    private const WILDCARD = [PersonalAccessToken::ABILITY_ALL];

    /**
     * @param mixed $requested
     * @return list<string> ['*'] when wildcard present, else the valid subset
     */
    private static function filterValid(mixed $requested): array
    {
        if (!is_array($requested)) {
            return [];
        }

        $clean = [];
        foreach ($requested as $ability) {
            if (!is_string($ability)) {
                continue;
            }

            $ability = trim($ability);

            if ($ability === PersonalAccessToken::ABILITY_ALL) {
                return self::WILDCARD;
            }

            if (self::isValid($ability) && !in_array($ability, $clean, true)) {
                $clean[] = $ability;
            }
        }

        return $clean;
    }
}
