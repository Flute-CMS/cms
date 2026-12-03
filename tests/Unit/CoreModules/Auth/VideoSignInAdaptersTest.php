<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Core\Exceptions\SocialBindException;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderSettings;
use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Hybridauth;
use Hybridauth\Provider\Kick;
use Hybridauth\Provider\X;
use Hybridauth\Provider\YouTube;
use ReflectionMethod;

/** YouTube and Kick adapters against canned answers, and the Twitter method's way onto OAuth 2.0. */
final class VideoSignInAdaptersTest extends FluteTestCase
{
    private const CONFIG = [
        'callback' => 'https://site.test/social/Kick',
        'keys' => ['id' => 'client-1', 'secret' => 'secret-1'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        require_once self::projectPath('app/Core/Modules/Auth/Hybrid/YouTube.php');
        require_once self::projectPath('app/Core/Modules/Auth/Hybrid/Kick.php');
        require_once __DIR__ . '/SocialAdapterFakes.php';
        require_once self::projectPath('tests/Support/translator_stub.php');
    }

    public function test_youtube_signs_in_as_the_channel_of_the_google_account(): void
    {
        $http = new QueuedHttpClient([(string) json_encode([
            'kind' => 'youtube#channelListResponse',
            'items' => [[
                'id' => 'UC_x5XG1OV2P6uZZ5FSM9Ttw',
                'snippet' => [
                    'title' => 'Google for Developers',
                    'thumbnails' => [
                        'default' => ['url' => 'https://yt3.example/88.jpg'],
                        'high' => ['url' => 'https://yt3.example/800.jpg'],
                    ],
                ],
            ]],
        ])]);
        $adapter = new YouTube(self::CONFIG, $http, new MemoryStorage(['YouTube.access_token' => 'tok']));

        $profile = $adapter->getUserProfile();

        self::assertSame('UC_x5XG1OV2P6uZZ5FSM9Ttw', $profile->identifier);
        self::assertSame('Google for Developers', $profile->displayName);
        self::assertSame('https://yt3.example/800.jpg', $profile->photoURL);
        self::assertSame('https://www.youtube.com/channel/UC_x5XG1OV2P6uZZ5FSM9Ttw', $profile->profileURL);
        self::assertSame('https://www.googleapis.com/youtube/v3/channels', $http->requests[0]['uri']);
        self::assertSame(['part' => 'snippet', 'mine' => 'true'], $http->requests[0]['parameters']);
        self::assertSame('Bearer tok', $http->requests[0]['headers']['Authorization']);
    }

    public function test_a_google_account_without_a_channel_is_refused_and_forgotten(): void
    {
        $storage = new MemoryStorage(['YouTube.access_token' => 'tok']);
        $http = new QueuedHttpClient([(string) json_encode([
            'kind' => 'youtube#channelListResponse',
            'pageInfo' => ['totalResults' => 0],
        ])]);
        $adapter = new YouTube(self::CONFIG, $http, $storage);

        try {
            $adapter->getUserProfile();
            self::fail('A Google account without a channel must not sign in.');
        } catch (SocialBindException $e) {
            self::assertSame('auth.errors.youtube_no_channel', $e->getMessage());
            self::assertNull($storage->get('YouTube.access_token'));
        }
    }

    public function test_kick_sends_an_s256_challenge_and_later_the_same_verifier(): void
    {
        $storage = new MemoryStorage();
        $http = new QueuedHttpClient(['{"access_token":"tok","token_type":"Bearer","expires_in":3600}']);
        $adapter = new Kick(self::CONFIG, $http, $storage);

        $url = ( new ReflectionMethod(Kick::class, 'getAuthorizeUrl') )->invoke($adapter);
        self::assertStringStartsWith('https://id.kick.com/oauth/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $verifier = $storage->get('Kick.pkce_code_verifier');
        self::assertIsString($verifier);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43,128}$/', $verifier);
        self::assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            $query['code_challenge'],
        );
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame('user:read', $query['scope']);
        self::assertSame('client-1', $query['client_id']);
        self::assertSame('code', $query['response_type']);

        ( new ReflectionMethod(Kick::class, 'exchangeCodeForAccessToken') )->invoke($adapter, 'auth-code');

        $token = $http->requests[0];
        self::assertSame('https://id.kick.com/oauth/token', $token['uri']);
        self::assertSame('POST', $token['method']);
        self::assertSame('application/x-www-form-urlencoded', $token['headers']['Content-Type']);
        self::assertSame(
            [
                'client_id' => 'client-1',
                'client_secret' => 'secret-1',
                'grant_type' => 'authorization_code',
                'redirect_uri' => 'https://site.test/social/Kick',
                'code_verifier' => $verifier,
                'code' => 'auth-code',
            ],
            $token['parameters'],
        );
        self::assertNull($storage->get('Kick.pkce_code_verifier'));
    }

    public function test_kick_profile_comes_from_the_current_user(): void
    {
        $http = new QueuedHttpClient([(string) json_encode([
            'message' => 'OK',
            'data' => [[
                'user_id' => 123,
                'name' => 'xqc',
                'email' => 'x@example.com',
                'profile_picture' => 'https://files.kick.example/xqc.webp',
            ]],
        ])]);
        $adapter = new Kick(self::CONFIG, $http, new MemoryStorage(['Kick.access_token' => 'tok']));

        $profile = $adapter->getUserProfile();

        self::assertSame('https://api.kick.com/public/v1/users', $http->requests[0]['uri']);
        self::assertSame('123', $profile->identifier);
        self::assertSame('xqc', $profile->displayName);
        self::assertSame('https://files.kick.example/xqc.webp', $profile->photoURL);
        self::assertSame('https://kick.com/xqc', $profile->profileURL);
        self::assertSame('x@example.com', $profile->email);
        self::assertNull($profile->emailVerified);
    }

    public function test_twitter_keys_saved_as_oauth2_go_through_the_x_adapter_and_old_ones_stay(): void
    {
        $settings = new class {
            use HandlesProviderSettings;

            /** @var list<string> */
            public array $nonKeySettingFields = [];

            /** @var array<string, array<string, mixed>> */
            public array $registeredProviders = [];

            /** @param array<string, mixed> $settings */
            public function map(array $settings): array
            {
                return $this->mapProviderSettings('Twitter', $settings);
            }
        };

        $current = $settings->map(['keys' => ['id' => 'client', 'secret' => 's'], 'version' => '2']);
        self::assertSame(X::class, $current['adapter']);
        self::assertSame('tweet.read users.read users.email', $current['scope']);

        $legacy = $settings->map(['keys' => ['id' => 'consumer', 'secret' => 's'], 'scope' => '']);
        self::assertArrayNotHasKey('adapter', $legacy);
        self::assertArrayNotHasKey('scope', $legacy);

        $hybridauth = new Hybridauth(
            [
                'callback' => 'https://site.test/social/Twitter',
                'providers' => ['Twitter' => ['enabled' => true] + $current],
            ],
            new QueuedHttpClient([]),
            new MemoryStorage(),
        );
        self::assertInstanceOf(X::class, $hybridauth->getAdapter('Twitter'));
    }

    public function test_a_twitter_row_moves_to_oauth2_only_when_created_or_given_another_client_id(): void
    {
        $catalog = new SocialDriverCatalog();
        $stored = ['keys' => ['id' => 'consumer-key', 'secret' => 's']];

        self::assertTrue($catalog->switchesToOAuth2('Twitter', [], 'client-id'));
        self::assertTrue($catalog->switchesToOAuth2('Twitter', $stored, 'client-id'));
        self::assertFalse($catalog->switchesToOAuth2('Twitter', $stored, 'consumer-key'));
        self::assertFalse($catalog->switchesToOAuth2('Discord', [], 'client-id'));
    }

    public function test_the_x_adapter_keeps_the_numeric_user_id_old_links_were_saved_with(): void
    {
        $http = new QueuedHttpClient(['{"data":{"id":"2244994945","name":"Developers","username":"XDevelopers"}}']);
        $adapter = new X(
            ['callback' => 'https://site.test/social/Twitter', 'keys' => ['id' => 'c', 'secret' => 's']],
            $http,
            new MemoryStorage(['X.access_token' => 'tok']),
        );

        $profile = $adapter->getUserProfile();

        self::assertSame('2244994945', $profile->identifier);
        self::assertSame('https://x.com/XDevelopers', $profile->profileURL);
    }
}
