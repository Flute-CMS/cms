<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use Flute\Core\Database\Entities\User;
use Flute\Core\Resilience\Locks;
use Throwable;

/**
 * Bridges the browser social login to a native app: a one-time code is exchanged for a personal access token.
 *
 * The return target MUST match the operator-configured allowlist, otherwise the
 * one-time code (which mints a token for the just-authenticated user) could be
 * redirected to an attacker.
 */
final class SocialLoginBridge
{
    private const SESSION_KEY = 'social_api_return';

    public function enabled(): bool
    {
        return $this->allowlist() !== [];
    }

    /** Validate a native return target against the configured allowlist. */
    public function isAllowedReturn(string $redirect): bool
    {
        if ($redirect === '') {
            return false;
        }

        foreach ($this->allowlist() as $prefix) {
            if ($prefix === '' || !str_starts_with($redirect, $prefix)) {
                continue;
            }

            // A prefix must end on a path boundary, or 'https://app.example.com' also matches '.example.com.evil.tld'.
            $rest = substr($redirect, strlen($prefix));

            if (
                $rest === ''
                || str_ends_with($prefix, '/')
                || str_starts_with($rest, '/')
                || str_starts_with($rest, '?')
                || str_starts_with($rest, '#')
            ) {
                return true;
            }
        }

        return false;
    }

    /** Remember the native return target for the duration of the OAuth round-trip. */
    public function storeReturn(string $redirect): void
    {
        session()->set(self::SESSION_KEY, $redirect);
    }

    /** Read and clear the stored return target (re-validated). */
    public function consumeReturn(): ?string
    {
        $return = session()->get(self::SESSION_KEY);
        session()->remove(self::SESSION_KEY);

        return is_string($return) && $this->isAllowedReturn($return) ? $return : null;
    }

    /** Mint a single-use code bound to the user, held in the cache for a short TTL. */
    public function issueCode(User $user): string
    {
        $plain = bin2hex(random_bytes(32));

        try {
            cache()->set($this->cacheKey($plain), $user->id, $this->ttl());
        } catch (Throwable $e) {
            logs()->warning('social.otc.store_failed: ' . $e->getMessage());
        }

        return $plain;
    }

    /** Redeem a one-time code, returning the bound user exactly once. */
    public function exchangeCode(#[\SensitiveParameter] string $code): ?User
    {
        if ($code === '') {
            return null;
        }

        $key = $this->cacheKey($code);

        try {
            $userId = cache()->get($key);
            if ($userId === null || Locks::acquire($key, $this->ttl()) === null) {
                return null;
            }
            cache()->deleteImmediately($key);
        } catch (Throwable) {
            return null;
        }

        if (!is_int($userId) && !( is_string($userId) && ctype_digit($userId) )) {
            return null;
        }

        $user = User::findByPK((int) $userId);

        return $user instanceof User ? $user : null;
    }

    /** @return list<string> */
    private function allowlist(): array
    {
        $configured = config('api.auth.social_return_allowlist', []);

        return is_array($configured) ? array_values(array_filter($configured, 'is_string')) : [];
    }

    private function ttl(): int
    {
        return max(30, (int) config('api.auth.social_code_ttl', 120));
    }

    private function cacheKey(#[\SensitiveParameter] string $plain): string
    {
        return 'social_otc.' . hash('sha256', $plain);
    }
}
