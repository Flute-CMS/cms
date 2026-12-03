<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Exception\InvalidAccessTokenException;
use Hybridauth\Provider\Telegram;
use OpenSSLAsymmetricKey;
use ReflectionClass;

final class TelegramIdTokenAudienceTest extends FluteTestCase
{
    private const BOT_ID = '123456789';

    public function test_a_bot_id_saved_as_a_number_matches_the_string_audience(): void
    {
        $claims = $this->verify((int) self::BOT_ID, self::BOT_ID);

        self::assertSame(self::BOT_ID, $claims['aud']);
    }

    public function test_a_token_for_another_bot_is_refused(): void
    {
        $this->expectException(InvalidAccessTokenException::class);

        $this->verify(self::BOT_ID, '987654321');
    }

    /** @return array<string, mixed> */
    private function verify(int|string $clientId, string $audience): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $public = openssl_pkey_get_public((string) openssl_pkey_get_details($key)['key']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $public);

        $encode = static fn(array $part): string => rtrim(
            strtr(base64_encode((string) json_encode($part)), '+/', '-_'),
            '=',
        );
        $signed =
            $encode(['alg' => 'RS256', 'kid' => 'k1'])
            . '.'
            . $encode([
                'iss' => 'https://oauth.telegram.org',
                'aud' => $audience,
                'sub' => '42',
                'exp' => time() + 60,
            ]);
        openssl_sign($signed, $signature, $key, OPENSSL_ALGO_SHA256);
        $token = $signed . '.' . rtrim(strtr(base64_encode((string) $signature), '+/', '-_'), '=');

        $provider = new class extends Telegram {
            public OpenSSLAsymmetricKey $key;

            public function __construct()
            {
            }

            protected function fetchJwksPublicKey(?string $kid): OpenSSLAsymmetricKey
            {
                return $this->key;
            }
        };
        $provider->key = $public;
        $property = ( new ReflectionClass(Telegram::class) )->getProperty('clientId');
        $property->setValue($provider, $clientId);

        $method = ( new ReflectionClass(Telegram::class) )->getMethod('verifyAndDecodeIdToken');

        return $method->invoke($provider, $token);
    }
}
