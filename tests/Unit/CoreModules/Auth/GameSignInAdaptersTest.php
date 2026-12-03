<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use ArrayObject;
use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Adapter\OAuth2;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\HttpClient\HttpClientInterface;
use Hybridauth\Provider\Discord;
use Hybridauth\Provider\Minecraft;
use Hybridauth\Provider\Telegram;
use Hybridauth\Storage\StorageImpl;

final class GameSignInAdaptersTest extends FluteTestCase
{
    private const MC_UUID = '069a79f444e94726a5befca90e38aaf5';

    /** @var ArrayObject<int, array{uri: string, method: string, parameters: mixed, headers: array<string, string>}> */
    private ArrayObject $requests;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Discord', 'Telegram', 'Minecraft'] as $adapter) {
            require_once self::projectPath("app/Core/Modules/Auth/Hybrid/{$adapter}.php");
        }
        $this->requests = new ArrayObject();
    }

    public function test_discord_prefers_the_display_name_and_drops_the_migrated_zero_tag(): void
    {
        $discord = new Discord(
            $this->config('Discord'),
            $this->http([
                [
                    200,
                    '{"id":"80351110224678912","username":"nelly","discriminator":"0","global_name":"Nelly",'
                        . '"avatar":"8342729096ea3675442027381ff50dfe","email":"nelly@discord.com","verified":true}',
                ],
            ]),
            $this->storage('Discord'),
        );

        $profile = $discord->getUserProfile();

        self::assertSame('https://discord.com/api/v10/users/@me', $this->requests[0]['uri']);
        self::assertSame('80351110224678912', $profile->identifier);
        self::assertSame('Nelly', $profile->displayName);
        self::assertSame('nelly', $profile->data['username']);
        self::assertSame('nelly@discord.com', $profile->emailVerified);
        self::assertSame(
            'https://cdn.discordapp.com/avatars/80351110224678912/8342729096ea3675442027381ff50dfe.png',
            $profile->photoURL,
        );
    }

    public function test_discord_keeps_a_legacy_tag_and_signs_in_at_the_current_authorize_url(): void
    {
        $discord = new Discord(
            $this->config('Discord'),
            $this->http([
                [200, '{"id":"1","username":"oldbot","discriminator":"1337","global_name":null}'],
            ]),
            $this->storage('Discord'),
        );

        self::assertSame('oldbot#1337', $discord->getUserProfile()->displayName);
        self::assertStringStartsWith('https://discord.com/oauth2/authorize?', $this->authorizeUrl($discord));
    }

    public function test_telegram_builds_the_name_from_the_documented_claims(): void
    {
        $telegram = new Telegram($this->config('Telegram'), $this->http([]), $this->storage('Telegram'));
        ( fn() => $this->storeData('id_token_claims', [
            'sub' => 'tg-sub',
            'id' => 42,
            'given_name' => 'John',
            'family_name' => 'Doe',
            'preferred_username' => 'johndoe',
        ]) )->call($telegram);

        $profile = $telegram->getUserProfile();

        self::assertSame('tg-sub', $profile->identifier);
        self::assertSame('John Doe', $profile->displayName);
        self::assertSame('https://t.me/johndoe', $profile->profileURL);
        self::assertSame(42, $profile->data['telegram_id']);
    }

    public function test_telegram_exchanges_the_code_with_basic_auth_pkce_and_the_client_id(): void
    {
        $telegram = new Telegram($this->config('Telegram'), $this->http([[200, '{}']]), $this->storage('Telegram'));

        ( fn() => $this->exchangeCodeForAccessToken('the-code') )->call($telegram);
        $request = $this->requests[0];

        self::assertSame('https://oauth.telegram.org/token', $request['uri']);
        self::assertSame('Basic ' . base64_encode('123:s'), $request['headers']['Authorization']);
        self::assertSame('123', (string) $request['parameters']['client_id']);
        self::assertSame('the-code', $request['parameters']['code']);
        self::assertNotEmpty($request['parameters']['code_verifier']);
        self::assertArrayNotHasKey('client_secret', $request['parameters']);
    }

    public function test_minecraft_walks_the_xbox_chain_to_the_java_profile(): void
    {
        $minecraft = new Minecraft(
            $this->config('Minecraft'),
            $this->http([
                [200, '{"Token":"xbl","DisplayClaims":{"xui":[{"uhs":"hash"}]}}'],
                [200, '{"Token":"xsts"}'],
                [200, '{"access_token":"mc","token_type":"Bearer","expires_in":86400}'],
                [
                    200,
                    '{"id":"'
                        . self::MC_UUID
                        . '","name":"Notch","skins":[{"state":"ACTIVE",'
                        . '"url":"https://textures.minecraft.net/texture/x","variant":"CLASSIC"}]}',
                ],
            ]),
            $this->storage('Minecraft'),
        );

        $profile = $minecraft->getUserProfile();

        self::assertSame(
            ['RpsTicket' => 'd=ms-token'],
            array_intersect_key($this->requests[0]['parameters']['Properties'], ['RpsTicket' => true]),
        );
        self::assertSame('application/json', $this->requests[0]['headers']['Content-Type']);
        self::assertSame('XBL3.0 x=hash;xsts', $this->requests[2]['parameters']['identityToken']);
        self::assertSame('Bearer mc', $this->requests[3]['headers']['Authorization']);
        self::assertSame('069a79f4-44e9-4726-a5be-fca90e38aaf5', $profile->identifier);
        self::assertSame('Notch', $profile->displayName);
        self::assertSame('https://textures.minecraft.net/texture/x', $profile->data['skin_url']);
        self::assertStringStartsWith(
            'https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize?',
            $this->authorizeUrl($minecraft),
        );
    }

    public function test_minecraft_names_the_xsts_refusal(): void
    {
        $minecraft = new Minecraft(
            $this->config('Minecraft'),
            $this->http([
                [200, '{"Token":"xbl","DisplayClaims":{"xui":[{"uhs":"hash"}]}}'],
                [
                    401,
                    '{"Identity":"0","XErr":2148916233,"Message":"","Redirect":"https://start.ui.xboxlive.com/CreateAccount"}',
                ],
            ]),
            $this->storage('Minecraft'),
        );

        $this->expectException(UnexpectedApiResponseException::class);
        $this->expectExceptionMessage('XErr 2148916233): the Microsoft account has no Xbox profile yet');

        $minecraft->getUserProfile();
    }

    public function test_minecraft_says_an_unapproved_azure_app_needs_review(): void
    {
        $minecraft = new Minecraft(
            $this->config('Minecraft'),
            $this->http([
                [200, '{"Token":"xbl","DisplayClaims":{"xui":[{"uhs":"hash"}]}}'],
                [200, '{"Token":"xsts"}'],
                [403, ''],
            ]),
            $this->storage('Minecraft'),
        );

        $this->expectException(UnexpectedApiResponseException::class);
        $this->expectExceptionMessage('aka.ms/mce-reviewappid');

        $minecraft->getUserProfile();
    }

    /** @return array<string, mixed> */
    private function config(string $provider): array
    {
        return ['callback' => "https://flute.test/social/{$provider}", 'keys' => ['id' => '123', 'secret' => 's']];
    }

    private function storage(string $provider): StorageImpl
    {
        $storage = new StorageImpl();
        $storage->set($provider . '.access_token', 'ms-token');

        return $storage;
    }

    private function authorizeUrl(OAuth2 $adapter): string
    {
        return (string) ( fn() => $this->getAuthorizeUrl() )->call($adapter);
    }

    /** @param list<array{0: int, 1: string}> $answers */
    private function http(array $answers): HttpClientInterface
    {
        return new class($answers, $this->requests) implements HttpClientInterface {
            private int $status = 0;

            /**
             * @param list<array{0: int, 1: string}> $answers
             * @param ArrayObject<int, mixed> $requests
             */
            public function __construct(
                private array $answers,
                private ArrayObject $requests,
            ) {
            }

            public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
            {
                $this->requests->append(compact('uri', 'method', 'parameters', 'headers'));
                [$this->status, $body] = array_shift($this->answers) ?? [500, ''];

                return $body;
            }

            public function getResponseBody()
            {
                return '';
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
        };
    }
}
