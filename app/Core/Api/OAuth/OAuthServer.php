<?php

declare(strict_types = 1);

namespace Flute\Core\Api\OAuth;

use DateTimeImmutable;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\OAuthAuthCode;
use Flute\Core\Database\Entities\OAuthClient;
use Flute\Core\Database\Entities\OAuthRefreshToken;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Modules\Auth\Services\AccessVersion;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * OAuth 2.0 / OIDC authorization-code engine (RFC 6749, PKCE RFC 7636).
 * Access tokens are ordinary personal tokens tagged with the client id: one token model, one auth path.
 */
final class OAuthServer
{
    private const CLIENT_KEYS_KEPT = 5;

    private const SPENT = 'oauth.code.spent.';

    private const SPENT_TTL = 3600;

    public function __construct(
        private PersonalAccessTokenService $tokens,
    ) {
    }

    /**
     * Validate an incoming /oauth/authorize request. Returns the resolved client,
     * redirect URI, scopes and PKCE parameters, or throws with the RFC error.
     *
     * @param array<string, mixed> $query
     * @return array{client: OAuthClient, redirect_uri: string, scopes: list<string>, state: ?string, code_challenge: ?string, code_challenge_method: ?string}
     */
    public function validateAuthorize(array $query): array
    {
        $client = $this->resolveClient((string) ( $query['client_id'] ?? '' ));

        if (!$client->allowsGrant('authorization_code')) {
            throw OAuthException::unauthorizedClient('This client may not use the authorization_code grant.');
        }

        $redirectUri = (string) ( $query['redirect_uri'] ?? '' );
        if ($redirectUri === '' || !$client->allowsRedirect($redirectUri)) {
            // Never redirect to an unregistered URI — surface as a hard error.
            throw OAuthException::invalidRequest('The redirect_uri is missing or not registered for this client.');
        }

        if ((string) ( $query['response_type'] ?? '' ) !== 'code') {
            throw OAuthException::invalidRequest('Only response_type=code is supported.');
        }

        $scopes = $client->filterScopes(OAuthScopes::sanitize($this->splitScopes($query['scope'] ?? '')));
        if ($scopes === []) {
            throw OAuthException::invalidScope('None of the requested scopes are permitted for this client.');
        }

        $challenge = isset($query['code_challenge']) ? (string) $query['code_challenge'] : null;
        $method = isset($query['code_challenge_method']) ? strtoupper((string) $query['code_challenge_method']) : null;

        if ($client->isPublic() && ( $challenge === null || $challenge === '' )) {
            throw OAuthException::invalidRequest('Public clients must supply a PKCE code_challenge.');
        }

        if ($challenge !== null && $challenge !== '' && $method !== 'S256') {
            throw OAuthException::invalidRequest('Only code_challenge_method=S256 is supported.');
        }

        return [
            'client' => $client,
            'redirect_uri' => $redirectUri,
            'scopes' => $scopes,
            'state' => isset($query['state']) ? (string) $query['state'] : null,
            'code_challenge' => $challenge,
            'code_challenge_method' => $challenge !== null && $challenge !== '' ? 'S256' : null,
        ];
    }

    /**
     * Mint the single-use authorization code once the user has consented.
     *
     * @param list<string> $scopes
     */
    public function issueCode(
        OAuthClient $client,
        User $user,
        string $redirectUri,
        array $scopes,
        ?string $challenge,
        ?string $method,
    ): string {
        $plain = bin2hex(random_bytes(32));
        $ttl = (int) config('api.oauth.code_ttl', 300);

        $code = new OAuthAuthCode();
        $code->code = OAuthAuthCode::hashCode($plain);
        $code->clientId = $client->clientId;
        $code->user = $user;
        $code->redirectUri = $redirectUri;
        $code->scopes = $scopes;
        $code->codeChallenge = $challenge;
        $code->codeChallengeMethod = $challenge !== null ? $method : null;
        $code->expiresAt = ElapsedTime::shift(new DateTimeImmutable(), $ttl);
        $code->createdAt = new DateTimeImmutable();
        $code->saveOrFail();

        return $plain;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed> the RFC 6749 token response
     */
    public function exchangeAuthorizationCode(array $params): array
    {
        $plainCode = (string) ( $params['code'] ?? '' );
        $code = OAuthAuthCode::findByPlainCode($plainCode);

        if (!$code instanceof OAuthAuthCode) {
            $this->revokeSpent($plainCode, $params);
        }
        if (!$code instanceof OAuthAuthCode || $code->isExpired()) {
            $this->deleteQuietly($code);

            throw OAuthException::invalidGrant('The authorization code is invalid or expired.');
        }

        $client = $this->resolveClient((string) ( $params['client_id'] ?? '' ));

        if ($code->clientId !== $client->clientId) {
            $this->deleteQuietly($code);

            throw OAuthException::invalidGrant('The code was issued to a different client.');
        }

        $this->authenticateClient($client, $params);

        if ($code->redirectUri !== (string) ( $params['redirect_uri'] ?? '' )) {
            throw OAuthException::invalidGrant('The redirect_uri does not match the authorization request.');
        }

        $this->verifyPkce(
            $code->codeChallenge,
            $code->codeChallengeMethod,
            (string) ( $params['code_verifier'] ?? '' ),
        );

        $user = $code->user;
        $scopes = $code->scopes;

        // Marked before the code is gone, so a replay arriving in between already finds it spent.
        cache()->set(
            self::SPENT . $code->code,
            [
                'user' => $user->id,
                'client' => $client->clientId,
                'challenge' => $code->codeChallenge,
                'method' => $code->codeChallengeMethod,
            ],
            self::SPENT_TTL,
        );

        if (db()->delete('oauth_auth_codes', ['id' => $code->id])->run() !== 1) {
            throw OAuthException::invalidGrant('The authorization code is invalid or expired.');
        }

        return $this->issueUserTokens($client, $user, $scopes);
    }

    /**
     * Refresh grant with rotation: the old access and refresh tokens are revoked, so a captured one dies on the next refresh.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function refreshAccessToken(array $params): array
    {
        $refresh = OAuthRefreshToken::findByPlainToken((string) ( $params['refresh_token'] ?? '' ));

        if (!$refresh instanceof OAuthRefreshToken || $refresh->isExpired()) {
            $this->deleteRefreshQuietly($refresh);

            throw OAuthException::invalidGrant('The refresh token is invalid or expired.');
        }

        $client = $this->resolveClient((string) ( $params['client_id'] ?? '' ));

        if ($refresh->clientId !== $client->clientId) {
            $this->deleteRefreshQuietly($refresh);

            throw OAuthException::invalidGrant('The refresh token was issued to a different client.');
        }

        if (!$client->allowsGrant('refresh_token')) {
            throw OAuthException::unauthorizedClient('This client may not use the refresh_token grant.');
        }

        $this->authenticateClient($client, $params);

        $user = $refresh->user;
        $scopes = array_values(array_intersect($refresh->scopes, $client->scopes));

        if (db()->delete('oauth_refresh_tokens', ['id' => $refresh->id])->run() !== 1) {
            throw OAuthException::invalidGrant('The refresh token is invalid or expired.');
        }
        if ($refresh->accessTokenId !== null) {
            $this->tokens->revoke($user, $refresh->accessTokenId);
        }
        if ($scopes === []) {
            throw OAuthException::invalidGrant('None of the granted scopes are permitted for this client any more.');
        }

        return $this->issueUserTokens($client, $user, $scopes);
    }

    /**
     * @param list<string> $scopes
     * @return array<string, mixed>
     */
    private function issueUserTokens(OAuthClient $client, User $user, array $scopes): array
    {
        try {
            return AccessVersion::guard($user, fn(): array => $this->storeUserTokens($client, $user, $scopes));
        } catch (AccessChangedException) {
            throw OAuthException::invalidGrant('The account\'s sign-ins were ended; sign in again.');
        }
    }

    /**
     * @param list<string> $scopes
     * @return array<string, mixed>
     */
    private function storeUserTokens(OAuthClient $client, User $user, array $scopes): array
    {
        $ttl = (int) config('api.oauth.access_ttl', 3600);
        $new = $this->tokens->issue($user, 'OAuth: ' . $client->name, $scopes, $ttl, $client->clientId);

        $response = [
            'access_token' => $new->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $new->token->expiresAt !== null
                ? max(1, $new->token->expiresAt->getTimestamp() - time())
                : $ttl,
            'scope' => implode(' ', $scopes),
        ];

        if ($client->allowsGrant('refresh_token')) {
            $response['refresh_token'] = $this->issueRefreshToken($client, $user, $scopes, $new->token->id);
        }

        return $response;
    }

    /** @param list<string> $scopes */
    private function issueRefreshToken(OAuthClient $client, User $user, array $scopes, ?int $accessTokenId): string
    {
        $plain = bin2hex(random_bytes(32));
        $ttl = (int) config('api.oauth.refresh_ttl', 2592000);

        $refresh = new OAuthRefreshToken();
        $refresh->token = OAuthRefreshToken::hashToken($plain);
        $refresh->clientId = $client->clientId;
        $refresh->user = $user;
        $refresh->accessTokenId = $accessTokenId;
        $refresh->scopes = $scopes;
        $refresh->expiresAt = ElapsedTime::shift(new DateTimeImmutable(), $ttl);
        $refresh->createdAt = new DateTimeImmutable();
        $refresh->saveOrFail();

        return $plain;
    }

    /**
     * RFC 6749 §4.1.2: a code presented again revokes what it was exchanged for. Refresh rotation leaves no
     * link back to the code, so everything the user holds from that client goes. Only the client the code
     * was issued to, with its secret and PKCE verifier, can set that off: knowing a spent code is not enough.
     *
     * @param array<string, mixed> $params
     */
    private function revokeSpent(string $plainCode, array $params): void
    {
        $key = self::SPENT . OAuthAuthCode::hashCode($plainCode);
        $spent = $plainCode === '' ? null : cache()->get($key);
        if (!is_array($spent)) {
            return;
        }
        $userId = (int) ( $spent['user'] ?? 0 );
        $clientId = (string) ( $spent['client'] ?? '' );
        if ($userId <= 0 || $clientId === '' || (string) ( $params['client_id'] ?? '' ) !== $clientId) {
            return;
        }

        $challenge = $spent['challenge'] ?? null;
        $method = $spent['method'] ?? null;

        try {
            $client = $this->resolveClient($clientId);
            if ($client->isPublic() && !is_string($challenge)) {
                // Neither a secret nor a verifier: nothing tells the client from whoever saw the code.
                return;
            }
            $this->authenticateClient($client, $params);
            $this->verifyPkce(
                is_string($challenge) ? $challenge : null,
                is_string($method) ? $method : null,
                (string) ( $params['code_verifier'] ?? '' ),
            );
        } catch (OAuthException) {
            // Answered as any unknown code: the caller learns nothing about it.
            return;
        }

        $this->revokeUserTokens($clientId, ['user_id' => $userId]);
    }

    /**
     * Codes, access and refresh tokens of a client, optionally narrowed to one user: any one left behind mints a new access token.
     *
     * @param array<string, int> $where
     */
    private function revokeUserTokens(string $clientId, array $where = []): void
    {
        db()->delete('oauth_auth_codes', ['client_id' => $clientId] + $where)->run();
        db()->delete('oauth_refresh_tokens', ['client_id' => $clientId] + $where)->run();
        foreach (PersonalAccessToken::query()
            ->where(['clientId' => $clientId] + $where)
            ->fetchAll() as $token) {
            $token->delete();
        }
    }

    private function deleteRefreshQuietly(?OAuthRefreshToken $refresh): void
    {
        if ($refresh === null) {
            return;
        }

        try {
            $refresh->delete();
        } catch (Throwable $e) {
            logs()->warning('oauth.refresh.delete_failed: ' . $e->getMessage());
        }
    }

    /**
     * client_credentials: a confidential client gets a machine token acting as itself, issued as an {@see ApiKey};
     * only its newest five stay active, so a client asking on every run does not pile up live keys.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function issueClientCredentials(array $params): array
    {
        $client = $this->resolveClient((string) ( $params['client_id'] ?? '' ));

        if (!$client->allowsGrant('client_credentials')) {
            throw OAuthException::unauthorizedClient('This client may not use the client_credentials grant.');
        }

        if ($client->isPublic()) {
            throw OAuthException::invalidClient('client_credentials requires a confidential client.');
        }

        $this->authenticateClient($client, $params);

        $requested = $this->splitScopes($params['scope'] ?? '');
        $scopes = $requested === [] ? $client->scopes : $client->filterScopes($requested);

        if ($scopes === []) {
            throw OAuthException::invalidScope('None of the requested scopes are permitted for this client.');
        }

        $active = ApiKey::query()
            ->where('clientId', $client->clientId)
            ->where('isActive', true)
            ->orderBy('id', 'DESC')
            ->fetchAll();
        foreach (array_slice($active, self::CLIENT_KEYS_KEPT - 1) as $old) {
            $old->isActive = false;
            $old->saveOrFail();
        }

        $plain = 'flute_cc_' . bin2hex(random_bytes(24));

        $key = new ApiKey();
        $key->key = ApiKey::hashPlainKey($plain);
        $key->name = 'OAuth CC: ' . $client->name;
        $key->scopes = array_values($scopes);
        $key->clientId = $client->clientId;
        $key->createdAt = new DateTimeImmutable();
        $key->saveOrFail();

        return [
            'access_token' => $plain,
            'token_type' => 'Bearer',
            'scope' => implode(' ', $scopes),
        ];
    }

    /**
     * Kill what a client holds: its client_credentials keys always (secret
     * rotated or client gone), and — when the client is deleted — the user
     * tokens it was issued too.
     */
    public function revokeClientTokens(string $clientId, bool $includeUserTokens): void
    {
        foreach (ApiKey::query()->where('clientId', $clientId)->where('isActive', true)->fetchAll() as $key) {
            $key->isActive = false;
            $key->saveOrFail();
        }

        if ($includeUserTokens) {
            $this->revokeUserTokens($clientId);
        }
    }

    private function resolveClient(string $clientId): OAuthClient
    {
        $client = OAuthClient::findByClientId($clientId);

        if (!$client instanceof OAuthClient) {
            throw OAuthException::invalidClient('Unknown client_id.');
        }

        return $client;
    }

    /** @param array<string, mixed> $params */
    private function authenticateClient(OAuthClient $client, array $params): void
    {
        if ($client->isPublic()) {
            return; // PKCE stands in for the secret.
        }

        $secret = (string) ( $params['client_secret'] ?? '' );

        if ($secret === '' || !$client->verifySecret($secret)) {
            throw OAuthException::invalidClient();
        }
    }

    private function verifyPkce(?string $challenge, ?string $method, string $verifier): void
    {
        if ($challenge === null) {
            return;
        }

        if ($verifier === '') {
            throw OAuthException::invalidGrant('A PKCE code_verifier is required.');
        }

        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        if ($method !== 'S256' || !hash_equals($challenge, $computed)) {
            throw OAuthException::invalidGrant('The PKCE code_verifier does not match.');
        }
    }

    /** @return list<string> */
    private function splitScopes(mixed $scope): array
    {
        if (is_array($scope)) {
            return array_values(array_filter($scope, 'is_string'));
        }

        if (!is_string($scope) || trim($scope) === '') {
            return [];
        }

        return preg_split('/\s+/', trim($scope)) ?: [];
    }

    private function deleteQuietly(?OAuthAuthCode $code): void
    {
        if ($code === null) {
            return;
        }

        try {
            $code->delete();
        } catch (Throwable $e) {
            logs()->warning('oauth.code.delete_failed: ' . $e->getMessage());
        }
    }
}
