<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Core\Auth\SocialAccounts;
use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Provider\Reddit;
use Hybridauth\Provider\Spotify;
use Hybridauth\Provider\TwitchTV;
use ReflectionMethod;

final class StreamingAndCommunityAdaptersTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['TwitchTV', 'Reddit', 'Spotify'] as $adapter) {
            require_once self::projectPath('app/Core/Modules/Auth/Hybrid/' . $adapter . '.php');
        }
        require_once __DIR__ . '/SocialAdapterFakes.php';
    }

    public function test_twitch_reads_helix_users_with_the_client_id_and_builds_the_channel_link(): void
    {
        $http = new QueuedHttpClient([
            '{"data":[{"id":"141981764","login":"twitchdev","display_name":"TwitchDev","type":"",'
                . '"broadcaster_type":"partner","profile_image_url":"https://static-cdn.jtvnw.net/u/8a6381c7.png",'
                . '"email":"dev@example.com","created_at":"2016-12-14T20:32:28Z"}]}',
        ]);
        $provider = new TwitchTV(
            ['callback' => 'https://example.com/social/Twitch', 'keys' => ['id' => 'cid', 'secret' => 's']],
            $http,
            new MemoryStorage(['TwitchTV.access_token' => 'tok']),
        );

        $profile = $provider->getUserProfile();
        $request = $http->requests[0];

        self::assertSame('https://api.twitch.tv/helix/users', $request['uri']);
        self::assertSame('cid', $request['headers']['Client-Id']);
        self::assertSame('Bearer tok', $request['headers']['Authorization']);
        self::assertSame('141981764', $profile->identifier);
        self::assertSame('TwitchDev', $profile->displayName);
        self::assertSame('https://www.twitch.tv/twitchdev', $profile->profileURL);
        self::assertSame('https://static-cdn.jtvnw.net/u/8a6381c7.png', $profile->photoURL);
        self::assertSame('dev@example.com', $profile->emailVerified, 'The address, never the boolean claim.');
    }

    public function test_twitch_without_a_verified_address_has_no_email(): void
    {
        $provider = new TwitchTV(
            ['callback' => 'https://example.com/social/Twitch', 'keys' => ['id' => 'cid', 'secret' => 's']],
            new QueuedHttpClient(['{"data":[{"id":"1","login":"a","display_name":"A","profile_image_url":""}]}']),
            new MemoryStorage(['TwitchTV.access_token' => 'tok']),
        );

        self::assertNull($provider->getUserProfile()->emailVerified);
    }

    public function test_reddit_uses_the_www_endpoints_its_own_user_agent_and_unescapes_the_avatar(): void
    {
        $http = new QueuedHttpClient([
            '{"id":"abc12","name":"spez","icon_img":"https://styles.redditmedia.com/t5_1/a.png?width=256&amp;s=f00"}',
        ]);
        $provider = new Reddit(
            ['callback' => 'https://example.com/social/Reddit', 'keys' => ['id' => 'cid', 'secret' => 's']],
            $http,
            new MemoryStorage(['Reddit.access_token' => 'tok']),
        );

        $profile = $provider->getUserProfile();
        $request = $http->requests[0];
        $authorize = ( new ReflectionMethod($provider, 'getAuthorizeUrl') )->invoke($provider);

        self::assertStringStartsWith('https://www.reddit.com/api/v1/authorize?', $authorize);
        self::assertStringContainsString('duration=permanent', $authorize);
        self::assertSame('https://oauth.reddit.com/api/v1/me', $request['uri']);
        self::assertSame('web:example.com:1.0 (Flute CMS)', $request['headers']['User-Agent']);
        self::assertSame('abc12', $profile->identifier);
        self::assertSame('https://www.reddit.com/user/spez/', $profile->profileURL);
        self::assertSame('https://styles.redditmedia.com/t5_1/a.png?width=256&s=f00', $profile->photoURL);
    }

    public function test_spotify_takes_the_first_image_and_never_vouches_for_the_address(): void
    {
        $http = new QueuedHttpClient([
            '{"id":"wizzler","display_name":"Wizzler","email":"w@example.com",'
                . '"external_urls":{"spotify":"https://open.spotify.com/user/wizzler"},'
                . '"images":[{"url":"https://i.scdn.co/image/large.jpg","height":300,"width":300},'
                . '{"url":"https://i.scdn.co/image/small.jpg","height":64,"width":64}]}',
        ]);
        $provider = new Spotify(
            ['callback' => 'https://example.com/social/Spotify', 'keys' => ['id' => 'cid', 'secret' => 's']],
            $http,
            new MemoryStorage(['Spotify.access_token' => 'tok']),
        );

        $profile = $provider->getUserProfile();

        self::assertSame('https://api.spotify.com/v1/me', $http->requests[0]['uri']);
        self::assertSame('wizzler', $profile->identifier);
        self::assertSame('https://i.scdn.co/image/large.jpg', $profile->photoURL);
        self::assertSame('https://open.spotify.com/user/wizzler', $profile->profileURL);
        self::assertNull($profile->emailVerified);
    }

    public function test_a_twitch_row_saved_under_the_adapter_name_is_the_twitch_network(): void
    {
        self::assertSame('Twitch', SocialAccounts::canonical('TwitchTV'));
        self::assertSame(['Twitch', 'TwitchTV'], SocialAccounts::storedKeys('Twitch'));
        self::assertSame(['Twitch', 'TwitchTV'], SocialAccounts::storedKeys('TwitchTV'));
        self::assertSame(['Discord'], SocialAccounts::storedKeys('Discord'));
    }
}
