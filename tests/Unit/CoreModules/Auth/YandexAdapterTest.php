<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Provider\Yandex;

final class YandexAdapterTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once self::projectPath('app/Core/Modules/Auth/Hybrid/Yandex.php');
        require_once __DIR__ . '/SocialAdapterFakes.php';
    }

    public function test_the_profile_is_read_with_the_oauth_header_and_mapped(): void
    {
        $http = new QueuedHttpClient([
            '{"id":"1000034426","login":"ivan","client_id":"c","first_name":"Иван","last_name":"Иванов",'
                . '"display_name":"ivan","real_name":"Иван Иванов","default_email":"test@yandex.ru",'
                . '"is_avatar_empty":false,"default_avatar_id":"131652443","sex":"male","birthday":"0000-12-23",'
                . '"psuid":"1.AAceCw"}',
        ]);
        $provider = new Yandex(
            ['callback' => 'https://example.com/social/Yandex', 'keys' => ['id' => 'c', 'secret' => 's']],
            $http,
            new MemoryStorage(['Yandex.access_token' => 'tok']),
        );

        $profile = $provider->getUserProfile();
        $request = $http->requests[0];

        self::assertSame('https://login.yandex.ru/info', $request['uri']);
        self::assertSame('OAuth tok', $request['headers']['Authorization']);
        self::assertArrayNotHasKey('oauth_token', $request['parameters']);
        self::assertSame('1000034426', $profile->identifier);
        self::assertSame('ivan', $profile->displayName);
        self::assertSame('test@yandex.ru', $profile->email);
        self::assertSame('https://avatars.yandex.net/get-yapic/131652443/islands-200', $profile->photoURL);
        self::assertNull($profile->birthYear);
        self::assertSame(12, $profile->birthMonth);
        self::assertSame(23, $profile->birthDay);
        self::assertNull($profile->profileURL);
    }
}
