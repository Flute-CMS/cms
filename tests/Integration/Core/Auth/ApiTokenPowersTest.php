<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use DateTimeImmutable;
use Flute\Admin\Packages\ApiIntegrations\Handlers\UpdateOAuthClientAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Http\Controllers\GameLinkAccountController;
use Flute\Core\Api\Http\Controllers\OAuthController;
use Flute\Core\Api\Http\Controllers\SocialAuthApiController;
use Flute\Core\Api\Http\Controllers\TokenApiController;
use Flute\Core\Api\Http\Middleware\AuthTokenMiddleware;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\OAuthClient;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\JsonResponse;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiTokenPowersTest extends IntegrationTestCase
{
    private const PASSWORD = 'Str0ng-pass-phrase';

    private const REDIRECT = 'https://app.example.test/cb';

    private const VERIFIER = 'verifier-verifier-verifier-verifier-verifier-x';

    private ?User $user = null;

    private ?OAuthClient $client = null;

    public function test_a_third_party_token_neither_signs_out_everything_nor_changes_the_password(): void
    {
        $this->boot();
        $user = $this->user();
        $tokens = app(PersonalAccessTokenService::class);

        try {
            $app = $tokens->issue($user, 'Mobile app');
            $oauth = $tokens->issue($user, 'OAuth: Example', ['openid', 'profile'], 3600, 'example-client');
            $controller = new TokenApiController();

            self::assertSame('insufficient_ability', $this->error($controller->logout($this->as($oauth->token, [
                'all' => true,
            ]))));
            self::assertSame('insufficient_ability', $this->error($controller->changePassword($this->as($oauth->token, [
                'current_password' => self::PASSWORD,
                'new_password' => 'An0ther-pass-phrase',
            ]))));
            self::assertSame('insufficient_ability', $this->error($controller->refresh($this->as($oauth->token))));
            self::assertNotNull($tokens->resolve($app->plainTextToken));

            $all = $controller->logout($this->as($app->token, ['all' => true]));
            self::assertSame(200, $all->getStatusCode());
            self::assertNull($tokens->resolve($oauth->plainTextToken));
        } finally {
            $this->cleanup();
        }
    }

    public function test_only_a_token_that_manages_tokens_may_refresh_itself(): void
    {
        $this->boot();
        $user = $this->user();
        $tokens = app(PersonalAccessTokenService::class);

        try {
            $reader = $tokens->issue($user, 'Reader', [TokenAbilities::PROFILE_READ]);
            $manager = $tokens->issue($user, 'Manager', [TokenAbilities::TOKENS_MANAGE]);
            $controller = new TokenApiController();

            self::assertSame('insufficient_ability', $this->error($controller->refresh($this->as($reader->token))));
            self::assertNotNull($tokens->resolve($reader->plainTextToken));
            self::assertSame(201, $controller->refresh($this->as($manager->token))->getStatusCode());
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_zero_ttl_never_makes_a_token_permanent(): void
    {
        $this->boot();
        $user = $this->user();
        $tokens = app(PersonalAccessTokenService::class);

        try {
            $short = $tokens->issue($user, 'Short', [TokenAbilities::TOKENS_MANAGE], 600);
            $answer = ( new TokenApiController() )->refresh($this->as($short->token, ['ttl' => 0]));
            self::assertSame(201, $answer->getStatusCode());
            self::assertNotNull(json_decode((string) $answer->getContent(), true)['data']['expires_at']);

            config()->set('api.auth.token_ttl', 3600);
            self::assertNotNull($tokens->issue($user, 'Login', null, -1)->token->expiresAt);
            self::assertNotContains('openid', TokenAbilities::defaults(), 'sign-in scopes are asked for, not given');
            $long = $tokens->issue($user, 'Long', null, 86400 * 365)->token->expiresAt;
            self::assertNotNull($long);
            self::assertLessThanOrEqual(
                time() + 3600 + 5,
                $long->getTimestamp(),
                'a client ttl stays under the site cap',
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_session_becomes_a_token_only_with_the_password_within_the_default_powers_and_with_an_end(): void
    {
        $app = $this->boot();
        $user = $this->user();
        $controller = new SocialAuthApiController();
        user()->setCurrentUser($user);

        try {
            $ask = static fn(array $body): JsonResponse => $controller->exchangeSession(FluteRequest::create(
                '/api/v1/auth/session/exchange',
                'POST',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: (string) json_encode($body),
            ));

            self::assertSame('invalid_credentials', $this->error($ask(['abilities' => ['*']])));

            $issued = $ask(['abilities' => ['*'], 'password' => self::PASSWORD, 'ttl' => 0]);
            self::assertSame(201, $issued->getStatusCode());
            $token = json_decode((string) $issued->getContent(), true)['data']['token'];
            self::assertNotContains(PersonalAccessToken::ABILITY_ALL, $token['abilities']);
            self::assertSame([], array_diff($token['abilities'], TokenAbilities::defaults()));
            self::assertNotNull($token['expires_at']);

            session()->set(GameLinkAccountController::SESSION_FROM_GAME, true);
            self::assertSame('unauthorized', $this->error($ask(['password' => self::PASSWORD])));

            $router = $app->get(RouterInterface::class);
            $router->registerAttributeRoutesFromClass(SocialAuthApiController::class);
            $router->registerAttributeRoutesFromClass(OAuthController::class);
            foreach (['api.v1.auth.session.exchange', 'oauth.authorize.decide'] as $name) {
                self::assertContains('csrf', (array) $router->getRoutes()->get($name)?->getDefault('_middleware'));
            }
        } finally {
            session()->remove(GameLinkAccountController::SESSION_FROM_GAME);
            user()->clearCurrentUser();
            $this->cleanup();
        }
    }

    public function test_one_authorization_code_raced_by_four_clients_gives_one_token(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid', 'profile'];
        $client->grants = ['authorization_code'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;

        try {
            $code = app(OAuthServer::class)->issueCode(
                $client,
                $user,
                self::REDIRECT,
                ['openid', 'profile'],
                self::challenge(),
                'S256',
            );
            $startAt = (string) ( microtime(true) + 1.5 );
            $procs = [];
            $pipes = [];
            foreach (range(0, 3) as $i) {
                $procs[$i] = proc_open(
                    [
                        PHP_BINARY,
                        dirname(__DIR__) . '/Fixtures/oauth-code-worker.php',
                        $startAt,
                        $code,
                        $client->clientId,
                        self::VERIFIER,
                        self::REDIRECT,
                    ],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes[$i],
                );
            }
            $won = 0;
            foreach ($procs as $i => $proc) {
                $won += (int) trim((string) stream_get_contents($pipes[$i][1]));
                proc_close($proc);
            }

            self::assertSame(1, $won);
            self::assertLessThanOrEqual(
                1,
                PersonalAccessToken::query()->where('clientId', $client->clientId)->count(),
                'a code presented again may revoke what it gave',
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_narrowing_a_client_revokes_what_it_was_issued_and_drops_its_secret(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->secret = OAuthClient::hashSecret('phpunit-secret');
        $client->confidential = true;
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid', 'profile'];
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;
        user()->setCurrentUser($user);

        try {
            $issued = app(PersonalAccessTokenService::class)->issue(
                $user,
                'OAuth',
                ['openid'],
                3600,
                $client->clientId,
            );
            $save = static fn(array $input): mixed => ( new UpdateOAuthClientAction() )(
                new PageContext(
                    ['id' => (string) $client->id, 'name' => 'PHPUnit', 'redirect_uris' => self::REDIRECT] + $input,
                    [],
                    static fn(): bool => true,
                ),
            );

            $save(['scopes' => ['openid', 'profile'], 'confidential' => '1']);
            self::assertNotNull(app(PersonalAccessTokenService::class)->resolve($issued->plainTextToken));

            $save(['scopes' => ['openid', 'profile'], 'confidential' => '0']);
            self::assertNull(app(PersonalAccessTokenService::class)->resolve($issued->plainTextToken));
            orm()->getHeap()->clean();
            self::assertNull(OAuthClient::findByPK($client->id)?->secret);
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_machine_client_keeps_only_its_newest_keys_alive(): void
    {
        $this->boot();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->secret = OAuthClient::hashSecret('phpunit-secret');
        $client->confidential = true;
        $client->redirectUris = [];
        $client->scopes = ['users:read'];
        $client->grants = ['client_credentials'];
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;

        try {
            $issued = [];
            foreach (range(1, 7) as $ignored) {
                $issued[] = app(OAuthServer::class)->issueClientCredentials([
                    'client_id' => $client->clientId,
                    'client_secret' => 'phpunit-secret',
                ])['access_token'];
            }

            self::assertCount(5, ApiKey::query()->where('clientId', $client->clientId)->where('isActive', true));
            self::assertNull(ApiKey::findByPlainKey($issued[0]));
            self::assertNotNull(ApiKey::findByPlainKey($issued[6]));
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_consent_page_may_send_its_form_only_to_the_client_it_names(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid', 'profile'];
        $client->grants = ['authorization_code'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;

        try {
            user()->setCurrentUser($user);
            $response = ( new OAuthController() )->authorize(FluteRequest::create('/oauth/authorize', 'GET', [
                'client_id' => $client->clientId,
                'redirect_uri' => self::REDIRECT,
                'response_type' => 'code',
                'scope' => 'openid profile',
                'code_challenge' => self::challenge(),
                'code_challenge_method' => 'S256',
            ]));

            self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
            self::assertStringEndsWith(
                "form-action 'self' https://app.example.test;",
                (string) $response->headers->get('Content-Security-Policy'),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_pkce_is_s256_only_and_a_reused_code_revokes_its_token(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid', 'profile'];
        $client->grants = ['authorization_code'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;
        $server = app(OAuthServer::class);
        $query = [
            'client_id' => $client->clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'scope' => 'openid profile',
            'code_challenge' => self::VERIFIER,
        ];

        try {
            foreach ([[], ['code_challenge_method' => 'plain']] as $method) {
                $refused = false;

                try {
                    $server->validateAuthorize($query + $method);
                } catch (\Flute\Core\Api\OAuth\OAuthException) {
                    $refused = true;
                }
                self::assertTrue($refused, 'a challenge without S256 is refused');
            }

            $code = $server->issueCode($client, $user, self::REDIRECT, ['openid'], self::challenge(), 'S256');
            $exchange = [
                'code' => $code,
                'client_id' => $client->clientId,
                'code_verifier' => self::VERIFIER,
                'redirect_uri' => self::REDIRECT,
            ];
            $server->exchangeAuthorizationCode($exchange);
            self::assertCount(1, PersonalAccessToken::query()->where('clientId', $client->clientId));

            $refused = false;

            try {
                $server->exchangeAuthorizationCode($exchange);
            } catch (\Flute\Core\Api\OAuth\OAuthException) {
                $refused = true;
            }
            self::assertTrue($refused, 'a code works once');
            self::assertCount(0, PersonalAccessToken::query()->where('clientId', $client->clientId));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_replayed_code_or_a_narrowed_client_leaves_no_refresh_token_alive(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid', 'profile'];
        $client->grants = ['authorization_code', 'refresh_token'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;
        $server = app(OAuthServer::class);
        $refreshes = static fn(): int => (int) db()
            ->select()
            ->from('oauth_refresh_tokens')
            ->where('client_id', $client->clientId)
            ->count();
        $exchange = static fn(): array => [
            'code' => $server->issueCode(
                $client,
                $user,
                self::REDIRECT,
                ['openid', 'profile'],
                self::challenge(),
                'S256',
            ),
            'client_id' => $client->clientId,
            'code_verifier' => self::VERIFIER,
            'redirect_uri' => self::REDIRECT,
        ];
        $refused = static function (callable $call): bool {
            try {
                $call();
            } catch (\Flute\Core\Api\OAuth\OAuthException) {
                return true;
            }

            return false;
        };

        try {
            $params = $exchange();
            $first = $server->exchangeAuthorizationCode($params);
            $server->refreshAccessToken(['refresh_token' => $first['refresh_token'], 'client_id' => $client->clientId]);
            self::assertSame(1, $refreshes());

            foreach ([
                ['code' => $params['code']],
                ['code' => $params['code'], 'client_id' => $client->clientId],
                ['code_verifier' => 'not-the-verifier-' . str_repeat('x', 43)] + $params,
            ] as $stranger) {
                self::assertTrue($refused(static fn() => $server->exchangeAuthorizationCode($stranger)));
                self::assertSame(1, $refreshes(), 'a spent code alone revokes nothing');
                self::assertCount(1, PersonalAccessToken::query()->where('clientId', $client->clientId));
            }

            self::assertTrue($refused(static fn() => $server->exchangeAuthorizationCode($params)));
            self::assertSame(0, $refreshes(), 'a replayed code revokes the rotated chain too');
            self::assertCount(0, PersonalAccessToken::query()->where('clientId', $client->clientId));

            $issued = $server->exchangeAuthorizationCode($exchange());
            $client->scopes = ['openid'];
            $client->saveOrFail();
            $narrowed = $server->refreshAccessToken([
                'refresh_token' => $issued['refresh_token'],
                'client_id' => $client->clientId,
            ]);
            self::assertSame('openid', $narrowed['scope'], 'a refresh never gives back a scope the client lost');
            $pending = $exchange();

            ( new UpdateOAuthClientAction() )(
                new PageContext(
                    [
                        'id' => (string) $client->id,
                        'name' => 'PHPUnit',
                        'redirect_uris' => self::REDIRECT,
                        'scopes' => [],
                        'confidential' => '0',
                    ],
                    [],
                    static fn(): bool => true,
                ),
            );
            self::assertSame(0, $refreshes(), 'narrowing a client revokes its refresh tokens');
            self::assertTrue(
                $refused(static fn() => $server->exchangeAuthorizationCode($pending)),
                'and its unspent codes',
            );
            self::assertTrue($refused(static fn() => $server->refreshAccessToken([
                'refresh_token' => $narrowed['refresh_token'],
                'client_id' => $client->clientId,
            ])));
        } finally {
            $this->cleanup();
        }
    }

    public function test_signing_an_oauth_token_out_ends_its_refresh_token_too(): void
    {
        $this->boot();
        $user = $this->user();
        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid'];
        $client->grants = ['authorization_code', 'refresh_token'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;
        $server = app(OAuthServer::class);

        try {
            $issued = $server->exchangeAuthorizationCode([
                'code' => $server->issueCode($client, $user, self::REDIRECT, ['openid'], self::challenge(), 'S256'),
                'client_id' => $client->clientId,
                'code_verifier' => self::VERIFIER,
                'redirect_uri' => self::REDIRECT,
            ]);
            $token = PersonalAccessToken::query()->where('clientId', $client->clientId)->fetchOne();
            self::assertInstanceOf(PersonalAccessToken::class, $token);

            ( new TokenApiController() )->logout($this->as($token));

            $refused = false;
            try {
                $server->refreshAccessToken([
                    'refresh_token' => $issued['refresh_token'],
                    'client_id' => $client->clientId,
                ]);
            } catch (\Flute\Core\Api\OAuth\OAuthException) {
                $refused = true;
            }
            self::assertTrue($refused, 'a signed-out client cannot mint a new pair');
        } finally {
            $this->cleanup();
        }
    }

    private static function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');
    }

    private function boot(): \Flute\Core\App
    {
        $app = $this->bootApp('/api/v1/auth/me');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Powers';
        $user->email = 'phpunit_powers_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->saveOrFail();

        return $this->user = $user;
    }

    /** @param array<string, mixed> $body */
    private function as(PersonalAccessToken $token, array $body = []): FluteRequest
    {
        $request = FluteRequest::create(
            '/api/v1/auth',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode($body),
        );
        $request->attributes->set(AuthTokenMiddleware::REQUEST_ATTRIBUTE, $token);

        return $request;
    }

    private function error(JsonResponse $response): ?string
    {
        return json_decode((string) $response->getContent(), true)['errors'][0]['code'] ?? null;
    }

    private function cleanup(): void
    {
        if ($this->client !== null) {
            db()->delete('oauth_auth_codes', ['client_id' => $this->client->clientId])->run();
            db()->delete('oauth_refresh_tokens', ['client_id' => $this->client->clientId])->run();
            db()->delete('oauth_clients', ['client_id' => $this->client->clientId])->run();
            db()->delete('api_keys', ['client_id' => $this->client->clientId])->run();
        }
        if ($this->user !== null) {
            db()->delete('personal_access_tokens', ['user_id' => $this->user->id])->run();
            db()->delete('users', ['id' => $this->user->id])->run();
        }
    }
}
