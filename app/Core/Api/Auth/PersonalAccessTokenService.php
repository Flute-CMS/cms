<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use DateTimeImmutable;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\AccessVersion;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Issues, resolves and revokes user personal-access tokens; the only place that knows the token format and lifetime policy.
 */
final class PersonalAccessTokenService
{
    /**
     * Mints a token; the plaintext is returned once and only its hash is persisted.
     * Abilities are sanitised against the known vocabulary, so a bad list never reaches the database. An owner who
     * already holds the configured maximum is refused with an {@see ApiException}.
     * @param list<string>|null $abilities null => configured defaults
     * @throws \Flute\Core\Exceptions\AccessChangedException when the owner's sign-ins were ended after `$user` was loaded
     */
    public function issue(
        User $user,
        string $name,
        ?array $abilities = null,
        ?int $ttlSeconds = null,
        ?string $clientId = null,
    ): NewAccessToken {
        return AccessVersion::guard($user, fn(): NewAccessToken => $this->store(
            $user,
            $name,
            $abilities,
            $ttlSeconds,
            $clientId,
        ));
    }

    /**
     * @param list<string>|null $abilities
     * @throws ApiException when the owner already holds the configured maximum
     */
    private function store(
        User $user,
        string $name,
        ?array $abilities,
        ?int $ttlSeconds,
        ?string $clientId,
    ): NewAccessToken {
        $this->pruneExpired($user);
        $this->assertUnderQuota($user);

        $plain = $this->generatePlainToken();

        [$ip, $userAgent] = $this->captureOrigin();

        $token = new PersonalAccessToken();
        $token->user = $user;
        $token->name = $this->normaliseName($name);
        $token->token = PersonalAccessToken::hashPlainToken($plain);
        $token->abilities = $abilities === null ? TokenAbilities::defaults() : TokenAbilities::sanitize($abilities);
        $token->expiresAt = $this->resolveExpiry($ttlSeconds);
        $token->createdIp = $ip;
        $token->lastUsedIp = $ip;
        $token->userAgent = $userAgent;
        $token->clientId = $clientId;
        $token->createdAt = new DateTimeImmutable();
        $token->saveOrFail();

        return new NewAccessToken($token, $plain);
    }

    public function resolve(#[\SensitiveParameter] string $plainToken): ?PersonalAccessToken
    {
        $token = PersonalAccessToken::findByPlainToken($plainToken);

        if ($token === null) {
            return null;
        }

        if ($token->isExpired()) {
            $this->deleteQuietly($token);

            return null;
        }

        return $token;
    }

    /**
     * Rotates a token: a fresh plaintext with the same name, abilities, client and remaining lifetime; the old one is revoked.
     *
     * Never outlives the token it replaces: without the clamp a short OAuth token could be laundered into a permanent one.
     */
    public function rotate(PersonalAccessToken $current, ?int $ttlSeconds = null): NewAccessToken
    {
        $user = $current->user;
        $name = $current->name;
        $abilities = $current->abilityList();
        $clientId = $current->clientId;

        if ($current->expiresAt !== null) {
            $remaining = max(1, $current->expiresAt->getTimestamp() - time());
            $ttlSeconds = $ttlSeconds === null || $ttlSeconds <= 0 ? $remaining : min($ttlSeconds, $remaining);
        }

        // Free the slot first so a full-quota holder can still rotate (net zero).
        $this->deleteQuietly($current);

        return $this->issue($user, $name, $abilities, $ttlSeconds, $clientId);
    }

    /** Revoke a single token owned by $user. Foreign tokens are silently ignored. */
    public function revoke(User $user, int $tokenId): bool
    {
        $token = PersonalAccessToken::findByPK($tokenId);

        if (!$token instanceof PersonalAccessToken || $token->user->id !== $user->id) {
            return false;
        }

        $this->revokeWithRefresh($token);

        return true;
    }

    /** Revoke every token of a user except (optionally) one to keep the current session alive. */
    public function revokeAll(User $user, ?int $exceptId = null): int
    {
        $count = 0;
        foreach (PersonalAccessToken::findAll(['user_id' => $user->id]) as $token) {
            if ($exceptId !== null && $token->id === $exceptId) {
                continue;
            }

            $this->revokeWithRefresh($token);
            $count++;
        }

        return $count;
    }

    /** A revoked OAuth access token takes its refresh token along, or the client mints a new pair from it. */
    private function revokeWithRefresh(PersonalAccessToken $token): void
    {
        db()->delete('oauth_refresh_tokens', ['access_token_id' => $token->id])->run();
        $this->deleteQuietly($token);
    }

    /** @return list<array<string, mixed>> */
    public function listFor(User $user): array
    {
        $tokens = PersonalAccessToken::query()->where('user_id', $user->id)->orderBy('created_at', 'DESC')->fetchAll();
        $data = [];
        foreach ($tokens as $token) {
            if ($token->isExpired() && $this->deleteQuietly($token)) {
                continue;
            }

            $data[] = [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilityList(),
                'created_ip' => $token->createdIp,
                'last_used_ip' => $token->lastUsedIp,
                'user_agent' => $token->userAgent,
                'client_id' => $token->clientId,
                'last_used_at' => $token->lastUsedAt?->format(DATE_ATOM),
                'expires_at' => $token->expiresAt?->format(DATE_ATOM),
                'created_at' => $token->createdAt->format(DATE_ATOM),
            ];
        }

        return $data;
    }

    /**
     * Best-effort origin (IP, User-Agent) for the audit line; never fatal, null outside an HTTP request.
     *
     * @return array{0: ?string, 1: ?string} [ip, userAgent]
     */
    private function captureOrigin(): array
    {
        try {
            $request = request();
            $ip = $request->getClientIp();
            $userAgent = $request->headers->get('User-Agent');

            return [
                is_string($ip) && $ip !== '' ? mb_substr($ip, 0, 45) : null,
                is_string($userAgent) && $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
            ];
        } catch (Throwable) {
            return [null, null];
        }
    }

    private function generatePlainToken(): string
    {
        $prefix = (string) config('api.auth.token_prefix', 'flute_pat_');

        return $prefix . bin2hex(random_bytes(24));
    }

    private function resolveExpiry(?int $ttlSeconds): ?DateTimeImmutable
    {
        // A caller's zero or negative ttl is no request at all: it must not turn into "never expires".
        $max = (int) config('api.auth.token_ttl', 0);
        $ttl = $ttlSeconds !== null && $ttlSeconds > 0 ? $ttlSeconds : $max;
        if ($max > 0) {
            $ttl = min($ttl, $max);
        }

        if ($ttl <= 0) {
            return null;
        }

        return ElapsedTime::shift(new DateTimeImmutable(), $ttl);
    }

    private function assertUnderQuota(User $user): void
    {
        $max = (int) config('api.auth.max_tokens_per_user', 20);

        if ($max <= 0) {
            return;
        }

        $current = PersonalAccessToken::query()->where('user_id', $user->id)->count();

        if ($current >= $max) {
            throw ApiException::tooManyTokens($max);
        }
    }

    private function pruneExpired(User $user): void
    {
        foreach (PersonalAccessToken::findAll(['user_id' => $user->id]) as $token) {
            if ($token->isExpired()) {
                $this->deleteQuietly($token);
            }
        }
    }

    private function normaliseName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            return 'API token';
        }

        return mb_substr($name, 0, 120);
    }

    private function deleteQuietly(PersonalAccessToken $token): bool
    {
        try {
            return $token->delete();
        } catch (Throwable $e) {
            logs()->warning('api.pat.delete_failed: ' . $e->getMessage());

            return false;
        }
    }
}
