<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Adapter\AbstractAdapter;
use Hybridauth\Exception\InvalidAccessTokenException;
use Hybridauth\Provider\Vkontakte;
use ReflectionMethod;

final class VkIdAdapterTest extends FluteTestCase
{
    private const TOKEN =
        '{"access_token":"at","refresh_token":"rt","id_token":"it","token_type":"Bearer",'
            . '"expires_in":3600,"user_id":1234567,"state":"s","scope":"vkid.personal_info email"}';

    private const USER =
        '{"user":{"user_id":"1234567","first_name":"Иван","last_name":"Иванов",'
            . '"avatar":"https://sun9-80.userapi.com/a.jpg","email":"ivan@example.com","sex":2,"verified":false,'
            . '"birthday":"01.02.1990"}}';

    protected function setUp(): void
    {
        parent::setUp();

        require_once self::projectPath('app/Core/Modules/Auth/Hybrid/Vkontakte.php');
        require_once __DIR__ . '/SocialAdapterFakes.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        AbstractAdapter::setFilterService(null);
        unset($_SERVER['REQUEST_METHOD']);

        parent::tearDown();
    }

    public function test_authorize_url_carries_pkce_and_a_space_separated_scope(): void
    {
        $provider = $this->provider(new QueuedHttpClient([]), new MemoryStorage(), [
            'scope' => 'email, vkid.personal_info',
        ]);

        $url = ( new ReflectionMethod($provider, 'getAuthorizeUrl') )->invoke($provider);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://id.vk.ru/authorize?', $url);
        self::assertSame('email vkid.personal_info', $query['scope']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertIsString($query['state']);
        self::assertGreaterThanOrEqual(32, strlen($query['state']));
        self::assertSame('https://example.com/social/Vkontakte', $query['redirect_uri']);
    }

    public function test_an_empty_scope_falls_back_to_the_default(): void
    {
        $provider = $this->provider(new QueuedHttpClient([]), new MemoryStorage(), ['scope' => '']);

        $url = ( new ReflectionMethod($provider, 'getAuthorizeUrl') )->invoke($provider);

        self::assertStringContainsString('scope=vkid.personal_info+email', $url);
    }

    public function test_a_public_app_exchanges_the_code_without_a_service_key_and_reads_the_profile(): void
    {
        $http = new QueuedHttpClient([self::TOKEN, self::USER]);
        $storage = new MemoryStorage();
        $provider = $this->provider($http, $storage);
        $this->finish($provider, $storage);

        $exchange = $http->requests[0];
        self::assertSame('https://id.vk.ru/oauth2/auth', $exchange['uri']);
        self::assertSame('POST', $exchange['method']);
        self::assertSame('dev-1', $exchange['parameters']['device_id']);
        self::assertSame('the-code', $exchange['parameters']['code']);
        self::assertNotEmpty($exchange['parameters']['code_verifier']);
        self::assertArrayNotHasKey('service_token', $exchange['parameters']);

        $profile = $provider->getUserProfile();

        self::assertSame('https://id.vk.ru/oauth2/user_info', $http->requests[1]['uri']);
        self::assertSame('at', $http->requests[1]['parameters']['access_token']);
        self::assertSame('1234567', $profile->identifier);
        self::assertSame('Иван Иванов', $profile->displayName);
        self::assertSame('ivan@example.com', $profile->email);
        self::assertSame('https://sun9-80.userapi.com/a.jpg', $profile->photoURL);
        self::assertSame('https://vk.com/id1234567', $profile->profileURL);
        self::assertSame('male', $profile->gender);
    }

    public function test_a_confidential_app_sends_its_service_key(): void
    {
        $http = new QueuedHttpClient([self::TOKEN]);
        $storage = new MemoryStorage();
        $provider = $this->provider($http, $storage, ['service_token' => ' svc ']);
        $this->finish($provider, $storage);

        self::assertSame('svc', $http->requests[0]['parameters']['service_token']);
    }

    public function test_an_error_on_the_callback_is_reported_with_its_code(): void
    {
        $storage = new MemoryStorage();
        $provider = $this->provider(new QueuedHttpClient([]), $storage);

        AbstractAdapter::setFilterService(new ArrayFilterService([
            'state' => (string) $storage->get('Vkontakte.authorization_state'),
            'error' => 'invalid_scope',
            'error_description' => 'scope is not allowed',
        ]));

        $this->expectException(InvalidAccessTokenException::class);
        $this->expectExceptionMessage('invalid_scope');

        ( new ReflectionMethod($provider, 'authenticateFinish') )->invoke($provider);
    }

    /** @param array<string, mixed> $extra */
    private function provider(QueuedHttpClient $http, MemoryStorage $storage, array $extra = []): Vkontakte
    {
        return new Vkontakte(
            array_replace([
                'callback' => 'https://example.com/social/Vkontakte',
                'keys' => ['id' => '51234567', 'secret' => ''],
            ], $extra),
            $http,
            $storage,
        );
    }

    private function finish(Vkontakte $provider, MemoryStorage $storage): void
    {
        AbstractAdapter::setFilterService(new ArrayFilterService([
            'state' => (string) $storage->get('Vkontakte.authorization_state'),
            'code' => 'the-code',
            'device_id' => 'dev-1',
        ]));

        ( new ReflectionMethod($provider, 'authenticateFinish') )->invoke($provider);
    }
}
