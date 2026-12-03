<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderSettings;
use Flute\Core\Modules\Auth\Services\Support\IdTokenJwt;
use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Adapter\AbstractAdapter;
use Hybridauth\Adapter\FilterService;
use Hybridauth\Exception\AuthorizationDeniedException;
use Hybridauth\Exception\InvalidAccessTokenException;
use Hybridauth\Provider\Apple;
use Hybridauth\Provider\Google;
use Hybridauth\Provider\Yahoo;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

final class SocialOidcAdaptersTest extends FluteTestCase
{
    private const SERVICES_ID = 'com.example.signin';

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/SocialAdapterFakes.php';
    }

    protected function tearDown(): void
    {
        AbstractAdapter::setFilterService(new FilterService());
        parent::tearDown();
    }

    public function test_apple_signs_its_client_secret_from_a_key_pasted_on_one_line(): void
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $ec);
        openssl_pkey_export($ec, $pem);

        $apple = $this->apple(['secret' => str_replace("\n", ' ', (string) $pem)], new QueuedHttpClient([]));
        $secret = (string) $this->prop($apple, 'clientSecret');

        [$header, $claims, $signature] = array_map(
            static fn(string $part): string => (string) base64_decode(strtr($part, '-_', '+/')),
            explode('.', $secret),
        );
        self::assertSame(['alg' => 'ES256', 'kid' => 'KEY1234567', 'typ' => 'JWT'], json_decode($header, true));
        $claims = json_decode($claims, true);
        self::assertSame(['TEAM123456', 'https://appleid.apple.com', self::SERVICES_ID], [
            $claims['iss'],
            $claims['aud'],
            $claims['sub'],
        ]);
        self::assertGreaterThan(time(), $claims['exp']);

        $signed = implode('.', array_slice(explode('.', $secret), 0, 2));
        $public = openssl_pkey_get_public((string) openssl_pkey_get_details($ec)['key']);
        self::assertSame(1, openssl_verify($signed, self::rawToDer($signature), $public, OPENSSL_ALGO_SHA256));
    }

    public function test_apple_sends_an_older_ready_made_jwt_secret_as_is(): void
    {
        $apple = $this->apple([
            'secret' => 'eyJhbGciOiJFUzI1NiJ9.e30.sig',
            'team_id' => '',
            'key_id' => '',
        ], new QueuedHttpClient([]));

        self::assertSame('eyJhbGciOiJFUzI1NiJ9.e30.sig', $this->prop($apple, 'clientSecret'));
    }

    public function test_apple_asks_for_a_form_post_answer(): void
    {
        $url = $this->authorizeUrl($this->apple([], new QueuedHttpClient([])));

        self::assertStringContainsString('response_mode=form_post', $url);
        self::assertStringContainsString('scope=name%20email', $url);
        self::assertMatchesRegularExpression('/[?&]nonce=[0-9a-f]{32}(&|$)/', $url);
    }

    public function test_apple_profile_comes_from_the_verified_id_token_and_the_first_sign_in_name(): void
    {
        $apple = $this->apple([], new QueuedHttpClient([]));
        [$token, $jwks] = $this->idToken([
            'iss' => 'https://appleid.apple.com',
            'aud' => self::SERVICES_ID,
            'sub' => '001234.abcdef',
            'email' => 'x1@privaterelay.appleid.com',
            'email_verified' => true,
            'nonce' => $this->startAppleSignIn($apple),
            'exp' => time() + 600,
            'iat' => time(),
        ]);
        ( new \ReflectionProperty($apple, 'httpClient') )->setValue($apple, new QueuedHttpClient([$jwks]));
        $this->validateExchange($apple, $token);
        AbstractAdapter::setFilterService(new ArrayFilterService([
            'user' => '{"name":{"firstName":"Ann","lastName":"Lee"},"email":"x1@privaterelay.appleid.com"}',
        ]));

        $profile = $apple->getUserProfile();

        self::assertSame('001234.abcdef', $profile->identifier);
        self::assertSame('x1@privaterelay.appleid.com', $profile->emailVerified);
        self::assertSame('Ann Lee', $profile->displayName);
    }

    public function test_apple_refuses_a_token_without_the_nonce_of_this_sign_in(): void
    {
        $apple = $this->apple([], new QueuedHttpClient([]));
        $this->startAppleSignIn($apple);
        [$token, $jwks] = $this->idToken([
            'iss' => 'https://appleid.apple.com',
            'aud' => self::SERVICES_ID,
            'sub' => '1',
            'nonce' => 'from-another-browser',
            'exp' => time() + 600,
        ]);
        ( new \ReflectionProperty($apple, 'httpClient') )->setValue($apple, new QueuedHttpClient([$jwks]));

        $this->expectExceptionMessage('nonce');
        $this->validateExchange($apple, $token);
    }

    public function test_apple_accepts_a_token_without_nonce_only_where_apple_says_it_is_unsupported(): void
    {
        foreach ([false, 'false'] as $supported) {
            $apple = $this->apple([], new QueuedHttpClient([]));
            $this->startAppleSignIn($apple);
            [$token, $jwks] = $this->idToken([
                'iss' => 'https://appleid.apple.com',
                'aud' => self::SERVICES_ID,
                'sub' => '1',
                'nonce_supported' => $supported,
                'exp' => time() + 600,
            ]);
            ( new \ReflectionProperty($apple, 'httpClient') )->setValue($apple, new QueuedHttpClient([$jwks]));
            $this->validateExchange($apple, $token);
        }

        $apple = $this->apple([], new QueuedHttpClient([]));
        $this->startAppleSignIn($apple);
        [$token, $jwks] = $this->idToken([
            'iss' => 'https://appleid.apple.com',
            'aud' => self::SERVICES_ID,
            'sub' => '1',
            'nonce_supported' => true,
            'exp' => time() + 600,
        ]);
        ( new \ReflectionProperty($apple, 'httpClient') )->setValue($apple, new QueuedHttpClient([$jwks]));

        $this->expectExceptionMessage('nonce');
        $this->validateExchange($apple, $token);
    }

    public function test_apple_cancel_is_a_denial_not_a_broken_setup(): void
    {
        AbstractAdapter::setFilterService(new ArrayFilterService(['error' => 'user_cancelled_authorize']));
        $apple = $this->apple([], new QueuedHttpClient([]));

        $this->expectException(AuthorizationDeniedException::class);
        ( new ReflectionMethod($apple, 'authenticateCheckError') )->invoke($apple);
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('rejectedIdTokens')]
    public function test_an_id_token_failing_a_claim_or_header_check_is_refused(array $claims, array $header): void
    {
        [$token, $jwks] = $this->idToken($claims + ['iss' => 'i', 'aud' => 'a'], 'k1', $header);

        $this->expectException(InvalidAccessTokenException::class);
        IdTokenJwt::verify($token, $jwks, 'i', 'a');
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function rejectedIdTokens(): iterable
    {
        yield 'expired' => [['exp' => time() - 120], []];
        yield 'issued in the future' => [['exp' => time() + 600, 'iat' => time() + 600], []];
        yield 'not RS256' => [['exp' => time() + 600], ['alg' => 'HS256']];
        yield 'no key id' => [['exp' => time() + 600], ['kid' => null]];
        yield 'other issuer' => [['exp' => time() + 600, 'iss' => 'x'], []];
    }

    public function test_jwk_to_pem_gives_the_same_key_as_the_php_jwt_test_vector(): void
    {
        // firebase/php-jwt tests/Unit/data: rsa-jwkset.json "jwk1" and rsa1-public.pub.
        $n =
            '0Ttga33B1yX4w77NbpKyNYDNSVCo8j-RlZaZ9tI-KfkV1d-tfsvI9ZPAheP11FoN52ceBaY5ltelHW-IKwCfyT0orLdsxLgowaXki9wo'
            . 'F1Azvcg2JVxQLv9aVjjAvy3CZFIG_EeN7J3nsyCXGnu1yMEbnvkWxA88__Q6HQ2K9wqfApkQ0LNlsK0YHz_sfjHNvRKxnbAJk7D5fUhZ'
            . 'unPZXOPHXFgA5SvLvMaNIXduMKJh4OMfuoLdJowXJAR9j31Mqz_is4FMhm_9Mq7vZZ-uF09htRvIR8tRY28oJuW1gKWyg7cQQpnjHgFy'
            . 'G3XLXWAeXclWqyh_LfjyHQjrYhyeFw';
        $expected =
            'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA0Ttga33B1yX4w77NbpKyNYDNSVCo8j+RlZaZ9tI+KfkV1d+tfsvI9ZPAheP11F'
            . 'oN52ceBaY5ltelHW+IKwCfyT0orLdsxLgowaXki9woF1Azvcg2JVxQLv9aVjjAvy3CZFIG/EeN7J3nsyCXGnu1yMEbnvkWxA88//Q6HQ2K'
            . '9wqfApkQ0LNlsK0YHz/sfjHNvRKxnbAJk7D5fUhZunPZXOPHXFgA5SvLvMaNIXduMKJh4OMfuoLdJowXJAR9j31Mqz/is4FMhm/9Mq7vZZ'
            . '+uF09htRvIR8tRY28oJuW1gKWyg7cQQpnjHgFyG3XLXWAeXclWqyh/LfjyHQjrYhyeFwIDAQAB';

        $pem = ( new ReflectionMethod(IdTokenJwt::class, 'rsaPem') )->invoke(
            null,
            (string) base64_decode(strtr($n, '-_', '+/')),
            "\x01\x00\x01",
        );

        self::assertSame($expected, preg_replace('/-----[A-Z ]+-----|\s/', '', (string) $pem));
    }

    public function test_a_der_signature_with_short_r_and_padded_s_becomes_two_32_byte_halves(): void
    {
        $r = str_repeat("\x11", 31);
        $s = "\x00" . str_repeat("\xF0", 32);
        $der = "\x30" . chr(2 + 31 + 2 + 33) . "\x02\x1F" . $r . "\x02\x21" . $s;

        $raw = ( new ReflectionMethod(IdTokenJwt::class, 'derToRaw') )->invoke(null, $der);

        self::assertSame("\x00" . $r . str_repeat("\xF0", 32), $raw);
    }

    public function test_apple_refuses_a_token_issued_to_another_app(): void
    {
        $apple = $this->apple([], new QueuedHttpClient([]));
        [$token, $jwks] = $this->idToken([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.other.app',
            'sub' => '1',
            'nonce' => $this->startAppleSignIn($apple),
            'exp' => time() + 600,
        ]);
        ( new \ReflectionProperty($apple, 'httpClient') )->setValue($apple, new QueuedHttpClient([$jwks]));

        $this->expectExceptionMessage('audience');
        $this->validateExchange($apple, $token);
    }

    public function test_a_token_signed_by_an_unlisted_key_is_refused(): void
    {
        [$token] = $this->idToken(['iss' => 'i', 'aud' => 'a', 'exp' => time() + 60]);
        [, $otherJwks] = $this->idToken(['iss' => 'i', 'aud' => 'a', 'exp' => time() + 60], 'other');

        $this->expectException(InvalidAccessTokenException::class);
        IdTokenJwt::verify($token, $otherJwks, 'i', 'a');
    }

    public function test_google_sign_in_shows_the_account_picker_and_api_scopes_force_consent(): void
    {
        $signIn = $this->authorizeUrl($this->google(null));
        self::assertStringContainsString('prompt=select_account', $signIn);
        self::assertStringNotContainsString('access_type', $signIn);

        $link = $this->authorizeUrl($this->google('openid email https://www.googleapis.com/auth/youtube.readonly'));
        self::assertStringContainsString('prompt=consent', $link);
        self::assertStringContainsString('access_type=offline', $link);
    }

    public function test_google_asks_openid_first_and_reads_the_discovery_userinfo_endpoint(): void
    {
        self::assertStringContainsString('scope=openid+profile+email', $this->authorizeUrl($this->google(null)));

        $http = new QueuedHttpClient([(string) json_encode([
            'sub' => '1101',
            'name' => 'Ann Lee',
            'email' => 'ann@gmail.com',
            'email_verified' => 'false',
        ])]);
        $storage = new MemoryStorage();
        $storage->set('google.access_token', 'token');
        $google = new Google(
            ['callback' => 'https://site.test/social/Google', 'keys' => ['id' => 'gid', 'secret' => 'gsecret']],
            $http,
            $storage,
        );

        $profile = $google->getUserProfile();

        self::assertSame('https://openidconnect.googleapis.com/v1/userinfo', $http->requests[0]['uri']);
        self::assertSame('1101', $profile->identifier);
        self::assertSame('', $profile->emailVerified, 'the string "false" is not a verified address');
    }

    public function test_yahoo_profile_survives_a_missing_image_set(): void
    {
        $yahoo = $this->yahoo(new QueuedHttpClient([(string) json_encode([
            'sub' => 'YH1',
            'name' => 'Jane Doe',
            'email' => 'jane@yahoo.com',
            'email_verified' => true,
            'picture' => 'https://s.yimg.com/jane.jpg',
        ])]));

        $profile = $yahoo->getUserProfile();

        self::assertSame(['YH1', 'Jane Doe', 'jane@yahoo.com', 'https://s.yimg.com/jane.jpg'], [
            $profile->identifier,
            $profile->displayName,
            $profile->emailVerified,
            $profile->photoURL,
        ]);
        self::assertSame('openid profile email', $this->prop($yahoo, 'scope'));
    }

    public function test_an_empty_saved_scope_falls_back_to_the_driver_default(): void
    {
        $settings = new class {
            use HandlesProviderSettings;

            /** @return array<string, mixed> */
            public function map(string $key, array $settings): array
            {
                return $this->mapProviderSettings($key, $settings);
            }
        };

        self::assertArrayNotHasKey('scope', $settings->map('Google', ['keys' => [], 'scope' => ' ']));
        self::assertSame(
            'openid profile email offline_access User.Read',
            $settings->map('MicrosoftGraph', ['keys' => [], 'scope' => ''])['scope'],
        );
        self::assertSame(
            'User.Read',
            $settings->map('MicrosoftGraph', ['keys' => [], 'scope' => 'User.Read'])['scope'],
        );
    }

    /** @param array<string, string> $keys */
    private function apple(array $keys, QueuedHttpClient $http): Apple
    {
        if (!isset($keys['secret'])) {
            $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            self::assertInstanceOf(OpenSSLAsymmetricKey::class, $ec);
            openssl_pkey_export($ec, $pem);
            $keys['secret'] = (string) $pem;
        }

        return new Apple(
            [
                'callback' => 'https://site.test/social/Apple',
                'keys' => $keys + ['id' => self::SERVICES_ID, 'team_id' => 'TEAM123456', 'key_id' => 'KEY1234567'],
            ],
            $http,
            new MemoryStorage(),
        );
    }

    private function google(?string $scope): Google
    {
        return new Google(
            array_filter([
                'callback' => 'https://site.test/social/Google',
                'keys' => ['id' => 'gid', 'secret' => 'gsecret'],
                'scope' => $scope,
            ]),
            new QueuedHttpClient([]),
            new MemoryStorage(),
        );
    }

    private function yahoo(QueuedHttpClient $http): Yahoo
    {
        $storage = new MemoryStorage();
        $storage->set('yahoo.access_token', 'token');

        return new Yahoo(
            [
                'callback' => 'https://site.test/social/Yahoo',
                'keys' => ['id' => 'yid', 'secret' => 'ysecret'],
            ],
            $http,
            $storage,
        );
    }

    /** @return string the nonce Apple will put into the id_token */
    private function startAppleSignIn(Apple $apple): string
    {
        parse_str((string) parse_url($this->authorizeUrl($apple), PHP_URL_QUERY), $query);

        return (string) $query['nonce'];
    }

    private function authorizeUrl(AbstractAdapter $adapter): string
    {
        return (string) ( new ReflectionMethod($adapter, 'getAuthorizeUrl') )->invoke($adapter);
    }

    private function validateExchange(Apple $apple, string $idToken): void
    {
        ( new ReflectionMethod($apple, 'validateAccessTokenExchange') )->invoke(
            $apple,
            (string) json_encode(['access_token' => 'a', 'token_type' => 'Bearer', 'id_token' => $idToken]),
        );
    }

    private function prop(object $object, string $name): mixed
    {
        return ( new \ReflectionProperty($object, $name) )->getValue($object);
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header
     * @return array{string, string} the signed token and a JWKS holding its key
     */
    private function idToken(array $claims, string $kid = 'k1', array $header = []): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $rsa = openssl_pkey_get_details($key)['rsa'];

        $signed =
            IdTokenJwt::encode((string) json_encode(array_filter($header + ['alg' => 'RS256', 'kid' => $kid])))
            . '.'
            . IdTokenJwt::encode((string) json_encode($claims));
        openssl_sign($signed, $signature, $key, OPENSSL_ALGO_SHA256);

        $jwks = json_encode([
            'keys' => [[
                'kty' => 'RSA',
                'kid' => $kid,
                'n' => IdTokenJwt::encode($rsa['n']),
                'e' => IdTokenJwt::encode($rsa['e']),
            ]],
        ]);

        return [$signed . '.' . IdTokenJwt::encode((string) $signature), (string) $jwks];
    }

    private static function rawToDer(string $raw): string
    {
        $int = static function (string $half): string {
            $half = ltrim($half, "\x00");
            if ($half === '' || ord($half[0]) > 0x7F) {
                $half = "\x00" . $half;
            }

            return "\x02" . chr(strlen($half)) . $half;
        };
        $body = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));

        return "\x30" . chr(strlen($body)) . $body;
    }
}
