<?php

declare(strict_types = 1);

namespace Hybridauth\Provider {
    use Flute\Core\Services\SteamService;
    use Flute\Tests\Unit\CoreModules\Auth\SteamSignInProfileTest;

    if (!function_exists(__NAMESPACE__ . '\steam')) {
        /** Namespace-local stub: the provider runs here without the application container. */
        function steam(): SteamService
        {
            return SteamSignInProfileTest::$steam;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Core\Integrations\ExternalApiRegistry;
    use Flute\Core\Services\SteamService;
    use Flute\Tests\Unit\Core\Integrations\ExternalApiTestCase;
    use GuzzleHttp\Psr7\Response;
    use Hybridauth\Provider\HttpsSteam;
    use Hybridauth\Storage\StorageImpl;

    /**
     * A Steam failure falls back to the public profile instead of failing sign-in.
     */
    final class SteamSignInProfileTest extends ExternalApiTestCase
    {
        public static SteamService $steam;

        private const ROBIN = '76561197960435530';

        private const SUMMARY =
            '{"response":{"players":[{"steamid":"76561197960435530","communityvisibilitystate":3,"profilestate":1,'
                . '"personaname":"Robin","profileurl":"https://steamcommunity.com/id/robinwalker/",'
                . '"avatar":"https://avatars.steamstatic.com/f1dd.jpg",'
                . '"avatarfull":"https://avatars.steamstatic.com/f1dd_full.jpg","realname":"Robin Walker",'
                . '"timecreated":1063407589,"loccountrycode":"US"}]}}';

        private string $key = 'STEAMKEY0123456789ABCDEF';

        protected function setUp(): void
        {
            parent::setUp();

            require_once $this->projectPath('app/Core/Modules/Auth/Hybrid/HttpsSteam.php');
            SteamService::clearStaticCaches();
            // The OpenID client reads the current request while it is built.
            $_SERVER['REQUEST_URI'] = '/social/Steam';
            $_SERVER['REQUEST_METHOD'] = 'GET';
        }

        protected function tearDown(): void
        {
            unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);

            parent::tearDown();
        }

        public function test_the_profile_comes_through_the_shared_client_and_is_asked_again_on_every_sign_in(): void
        {
            $provider = $this->provider([self::body(self::SUMMARY), self::body(self::SUMMARY)]);

            $profile = $provider->getUserProfileWebAPI('ignored', self::ROBIN);

            self::assertSame(
                [
                    'displayName' => 'Robin',
                    'firstName' => 'Robin Walker',
                    'photoURL' => 'https://avatars.steamstatic.com/f1dd_full.jpg',
                    'profileURL' => 'https://steamcommunity.com/id/robinwalker/',
                    'country' => 'US',
                ],
                $profile,
            );
            parse_str($this->requests[0]->getUri()->getQuery(), $query);
            self::assertSame($this->key, $query['key'], 'The key is the site one, not the argument.');
            self::assertSame([['extapi', 'steam']], $this->spent);

            $provider->getUserProfileWebAPI('ignored', self::ROBIN);
            self::assertCount(2, $this->requests);
        }

        public function test_an_unavailable_steam_gives_an_empty_profile_instead_of_an_error(): void
        {
            $provider = $this->provider([new Response(503)]);

            self::assertSame([], $provider->getUserProfileWebAPI('ignored', self::ROBIN));
        }

        public function test_a_failing_steam_serves_the_profile_of_the_previous_sign_in(): void
        {
            $provider = $this->provider([self::body(self::SUMMARY), new Response(503)]);
            $provider->getUserProfileWebAPI('ignored', self::ROBIN);

            self::assertSame('Robin', $provider->getUserProfileWebAPI('ignored', self::ROBIN)['displayName']);
        }

        public function test_without_the_site_key_nothing_is_sent(): void
        {
            $this->key = '';
            $provider = $this->provider([self::body(self::SUMMARY)]);

            self::assertSame([], $provider->getUserProfileWebAPI('a-key-of-the-provider-row', self::ROBIN));
            self::assertSame([], $this->requests);
        }

        /** @param list<mixed> $responses */
        private function provider(array $responses): HttpsSteam
        {
            $api = $this->api($responses, register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
                $registry,
                fn(): string => $this->key,
            ));
            self::$steam = new SteamService($this->key, $api);

            return new HttpsSteam(['callback' => 'https://flute.test/social/Steam'], null, new StorageImpl());
        }

        private static function body(string $json): Response
        {
            return new Response(200, ['Content-Type' => 'application/json'], $json);
        }
    }
}
