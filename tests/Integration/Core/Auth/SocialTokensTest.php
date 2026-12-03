<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Cycle\Migrations\Capsule;
use Cycle\Migrations\Migration;
use Flute\Core\App;
use Flute\Core\Auth\SocialTokens;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Auth\Services\SocialService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use Hybridauth\HttpClient\HttpClientInterface;
use Hybridauth\Provider\Discord;
use Hybridauth\Storage\StorageImpl;
use Hybridauth\User\Profile;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SocialTokensTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const SCOPE = 'https://www.googleapis.com/auth/youtube.readonly';

    /** @var list<int> */
    private array $networks = [];

    /** @var list<int> */
    private array $links = [];

    public function test_linking_asks_for_the_required_scopes_on_top_of_the_providers_own(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $entity = new SocialNetwork();
        $entity->key = 'PhpunitNet';

        self::assertSame(['entity' => $entity], $tokens->widen(['entity' => $entity], 'Google'), 'nothing required');

        $tokens->require('phpunitnet', self::SCOPE);
        $tokens->require('PhpunitNet', self::SCOPE);

        self::assertSame([self::SCOPE], $tokens->scopes('PHPUNITNET'));
        self::assertSame(
            'https://www.googleapis.com/auth/userinfo.profile https://www.googleapis.com/auth/userinfo.email '
            . self::SCOPE,
            $tokens->widen(['entity' => $entity], 'Google')['scope'],
        );
        self::assertSame(
            'openid ' . self::SCOPE,
            $tokens->widen(['entity' => $entity, 'scope' => 'openid'], 'Google')['scope'],
        );
    }

    public function test_tokens_are_kept_encrypted_and_only_for_a_provider_an_extension_needs(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $got = ['access_token' => 'ACCESS-SECRET', 'refresh_token' => 'REFRESH-SECRET', 'expires_at' => time() + 3600];

        self::assertSame(['photoUrl' => 'x'], $tokens->keep(['photoUrl' => 'x'], 'PhpunitNet', $got));

        $tokens->require('PhpunitNet', self::SCOPE);
        $kept = $tokens->keep(['photoUrl' => 'x'], 'PhpunitNet', $got);

        self::assertSame('x', $kept['photoUrl']);
        self::assertStringNotContainsString('SECRET', (string) json_encode($kept));
        self::assertSame(
            ['photoUrl' => 'x'],
            $tokens->keep(['photoUrl' => 'x'], 'PhpunitNet', []),
            'no token, nothing kept',
        );
    }

    public function test_a_good_token_is_given_a_stale_scope_set_is_not(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $user = $this->linked($tokens, ['access_token' => 'A1', 'expires_at' => time() + 3600]);

        self::assertSame('A1', $tokens->accessToken($user, 'Google'));
        self::assertTrue($tokens->linked($user, 'Google'));

        $tokens->require('Google', 'https://www.googleapis.com/auth/another');

        self::assertNull($tokens->accessToken($user, 'Google'), 'linked before the new scope was needed');
        self::assertFalse($tokens->linked($user, 'Google'));
    }

    public function test_an_expiring_token_is_renewed_once_and_the_refresh_token_is_kept(): void
    {
        $http = new SocialTokensFakeHttp(200, '{"access_token":"A2","expires_in":3600,"token_type":"Bearer"}');
        $app = $this->boot();
        $app->getContainer()->set(SocialTokens::class, new SocialTokens($http));
        $tokens = $app->get(SocialTokens::class);
        $user = $this->linked($tokens, ['access_token' => 'A1', 'refresh_token' => 'R1', 'expires_at' => time() - 1]);

        self::assertSame('A2', $tokens->accessToken($user, 'Google'));
        self::assertSame('A2', $tokens->accessToken($user, 'Google'));
        self::assertCount(1, $http->calls);
        self::assertSame('https://oauth2.googleapis.com/token', $http->calls[0][0]);
        self::assertSame('refresh_token', $http->calls[0][1]['grant_type']);
        self::assertSame('R1', $http->calls[0][1]['refresh_token']);
        self::assertSame('client-id', $http->calls[0][1]['client_id']);

        $http->status = 400;
        $http->body = '{"error":"invalid_grant"}';
        $this->expire($user);

        self::assertNull($tokens->accessToken($user, 'Google'));
        self::assertNull($tokens->accessToken($user, 'Google'), 'the refused grant is forgotten: link again');
        self::assertCount(2, $http->calls);
    }

    public function test_a_network_failure_keeps_the_tokens_for_the_next_try(): void
    {
        $http = new SocialTokensFakeHttp(503, 'down');
        $app = $this->boot();
        $app->getContainer()->set(SocialTokens::class, new SocialTokens($http));
        $tokens = $app->get(SocialTokens::class);
        $user = $this->linked($tokens, ['access_token' => 'A1', 'refresh_token' => 'R1', 'expires_at' => time() - 1]);

        self::assertNull($tokens->accessToken($user, 'Google'));

        $http->status = 200;
        $http->body = '{"access_token":"A3","expires_in":3600}';

        self::assertSame('A3', $tokens->accessToken($user, 'Google'));
    }

    public function test_twitch_is_linked_through_the_hybridauth_adapter_of_its_own_name(): void
    {
        $this->boot();
        $network = $this->network('Twitch');

        self::assertSame($network->id, social()->retrieveSocialNetwork('TwitchTV')['entity']->id);
        self::assertArrayHasKey('TwitchTV', social()->getAll(false));
        self::assertSame('client-id', app(SocialTokens::class)->clientId('Twitch'));
    }

    public function test_a_discord_link_keeps_only_the_sealed_tokens(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $network = $this->network('Discord');
        $user = $this->account(0);
        $profile = new Profile();
        $profile->identifier = 'd-' . $user->id;
        $profile->displayName = 'phpunit';
        $got = ['access_token' => 'ACCESS-SECRET', 'refresh_token' => 'REFRESH-SECRET', 'expires_at' => time() + 3600];
        $adapter = new Discord(
            ['callback' => 'https://example.test/', 'keys' => ['id' => 'a', 'secret' => 'b']],
            null,
            new StorageImpl(),
        );
        $adapter->setAccessToken($got);
        $social = new SocialTokensBinding(['profile' => $profile, 'adapter' => $adapter, 'tokens' => $got]);
        $testing = clone $network;
        $testing->settings = ['keys' => ['id' => 'client-id', 'secret' => 'client-secret']];
        $social->registerSocial($testing);

        self::assertNotSame([], $tokens->scopes('Discord'), 'role connections need the member token');

        $social->bindSocialNetwork($user, 'Discord');
        $this->links[] = (int) $this->row($user)['id'];

        self::assertStringNotContainsString('SECRET', (string) $this->row($user)['additional']);
        self::assertSame('ACCESS-SECRET', $tokens->accessToken($user, 'Discord'));
    }

    public function test_a_numeric_provider_id_is_bound_as_text(): void
    {
        $this->boot();
        $network = $this->network('Discord');
        $user = $this->account(0);
        $profile = new Profile();
        $profile->identifier = 900_000_000 + $user->id;
        $profile->displayName = 'phpunit';
        $adapter = new Discord(
            ['callback' => 'https://example.test/', 'keys' => ['id' => 'a', 'secret' => 'b']],
            null,
            new StorageImpl(),
        );
        $social = new SocialTokensBinding(['profile' => $profile, 'adapter' => $adapter, 'tokens' => []]);
        $testing = clone $network;
        $testing->settings = ['keys' => ['id' => 'client-id', 'secret' => 'client-secret']];
        $social->registerSocial($testing);

        $social->bindSocialNetwork($user, 'Discord');

        $link = UserSocialNetwork::query()
            ->where(['user.id' => $user->id, 'socialNetwork.id' => $network->id])
            ->fetchOne();
        self::assertInstanceOf(UserSocialNetwork::class, $link);
        $this->links[] = $link->id;
        self::assertSame((string) $profile->identifier, $link->value);
    }

    public function test_a_token_kept_open_before_is_read_and_sealed(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $network = $this->network('Discord');
        $soon = ( new \DateTime('+1 hour') )->setTimezone(new \DateTimeZone('Europe/Berlin'));

        foreach ([time() + 3600, json_decode((string) json_encode($soon), true)] as $i => $expiresAt) {
            $user = $this->account($i);
            $link = new UserSocialNetwork();
            $link->user = $user;
            $link->socialNetwork = $network;
            $link->value = 'd-' . $user->id;
            $link->setAdditional([
                'access_token' => 'OPEN-ACCESS',
                'refresh_token' => 'OPEN-REFRESH',
                'expires_at' => $expiresAt,
                'photoUrl' => 'x',
            ]);
            $link->save();
            $this->links[] = $link->id;

            self::assertSame('OPEN-ACCESS', $tokens->accessToken($user, 'Discord'));
            $stored = (string) $this->row($user)['additional'];
            self::assertStringNotContainsString('OPEN-', $stored);
            self::assertSame('x', json_decode($stored, true)['photoUrl']);
            self::assertSame('OPEN-ACCESS', $tokens->accessToken($user, 'Discord'));
        }
    }

    public function test_the_migration_seals_every_open_token_once(): void
    {
        $tokens = $this->boot()->get(SocialTokens::class);
        $network = $this->network('Discord');
        $user = $this->account(0);
        $link = new UserSocialNetwork();
        $link->user = $user;
        $link->socialNetwork = $network;
        $link->value = 'd-' . $user->id;
        $link->setAdditional([
            'access_token' => 'OPEN-ACCESS',
            'refresh_token' => 'OPEN-REFRESH',
            'expires_at' => time() + 3600,
            'photoUrl' => 'x',
        ]);
        $link->save();
        $this->links[] = $link->id;

        require_once
            self::projectPath('app/Core/Database/Migrations/20261016.120000_0_0_default_seal_open_social_tokens.php');
        $migration = $this->migration('Migration\\OrmDefaultSealOpenSocialTokens');
        $migration->up();
        $sealed = (string) $this->row($user)['additional'];

        self::assertStringNotContainsString('OPEN-', $sealed);
        self::assertSame(['oauth', 'photoUrl'], array_keys((array) json_decode($sealed, true)));

        $migration->up();

        self::assertSame($sealed, (string) $this->row($user)['additional'], 'a second run changes nothing');
        self::assertSame('OPEN-ACCESS', $tokens->accessToken($user, 'Discord'));
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach ($this->links as $id) {
                    db()->delete('user_social_networks')->where('id', $id)->run();
                }
                foreach ($this->networks as $id) {
                    db()->delete('social_networks')->where('id', $id)->run();
                }
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        // The renewal names an absolute callback; the shipped config leaves the site address empty.
        config()->set('app.url', 'https://flute.test');

        return $app;
    }

    /** @param array<string, mixed> $got */
    private function linked(SocialTokens $tokens, array $got): User
    {
        $network = $this->network('Google');
        $tokens->require('Google', self::SCOPE);
        $user = $this->account(0);
        $link = new UserSocialNetwork();
        $link->user = $user;
        $link->socialNetwork = $network;
        $link->value = 'g-' . $user->id;
        $link->setAdditional($tokens->keep([], 'Google', $got));
        $link->save();
        $this->links[] = $link->id;

        return $user;
    }

    private function network(string $key): SocialNetwork
    {
        $network = SocialNetwork::findOne(['key' => $key]);
        if (!$network instanceof SocialNetwork) {
            $network = new SocialNetwork();
            $network->key = $key;
            $network->settings = [];
            $network->icon = '';
            $network->enabled = true;
            $network->allowToRegister = false;
            $network->saveOrFail();
            $this->networks[] = $network->id;
        }
        $testing = clone $network;
        $testing->settings = ['keys' => ['id' => 'client-id', 'secret' => 'client-secret']];
        social()->registerSocial($testing);

        return $network;
    }

    /** @return array<string, mixed> the stored row of the Discord link, as the database holds it */
    private function row(User $user): array
    {
        return db()
            ->select('id', 'additional')
            ->from('user_social_networks')
            ->where('value', 'd-' . $user->id)
            ->fetchAll()[0];
    }

    private function migration(string $class): Migration
    {
        $migration = ( new $class() )->withCapsule(new Capsule(db()));
        self::assertInstanceOf(Migration::class, $migration);

        return $migration;
    }

    private function expire(User $user): void
    {
        $link = UserSocialNetwork::query()
            ->where(['user.id' => $user->id, 'socialNetwork.key' => 'Google'])
            ->fetchOne();
        self::assertInstanceOf(UserSocialNetwork::class, $link);
        $kept = json_decode(encrypt()->decryptString((string) $link->getAdditional()['oauth']), true);
        $kept['tokens']['expires_at'] = time() - 1;
        $link->setAdditional(['oauth' => encrypt()->encryptString((string) json_encode($kept))]);
        $link->save();
    }
}

final class SocialTokensFakeHttp implements HttpClientInterface
{
    /** @var list<array{0: string, 1: array<string, mixed>}> */
    public array $calls = [];

    public function __construct(
        public int $status,
        public string $body,
    ) {
    }

    public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
    {
        $this->calls[] = [(string) $uri, (array) $parameters];

        return $this->body;
    }

    public function getResponseBody()
    {
        return $this->body;
    }

    public function getResponseHeader()
    {
        return [];
    }

    public function getResponseHttpCode()
    {
        return $this->status;
    }

    public function getResponseClientError()
    {
        return null;
    }
}

final class SocialTokensBinding extends SocialService
{
    /** @param array<string, mixed> $answer */
    public function __construct(
        private readonly array $answer,
    ) {
        parent::__construct();
    }

    public function authenticate(string $providerName, bool $bind = false): array
    {
        return $this->answer;
    }
}
