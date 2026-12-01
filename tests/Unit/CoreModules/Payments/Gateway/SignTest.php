<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\Support\Sign;
use Flute\Tests\Support\FluteTestCase;

final class SignTest extends FluteTestCase
{
    public function test_join_hashes_the_parts_in_the_given_order(): void
    {
        self::assertSame(md5('123:100:secret2:test_order'), Sign::join(['123', '100', 'secret2', 'test_order']));
        self::assertSame(sha1('a&b&7'), Sign::join(['a', 'b', 7], '&', 'sha1'));
        self::assertSame(hash('sha256', 'ab'), Sign::join(['a', null, 'b'], '', 'sha256'));
        self::assertNotSame(Sign::join(['a', 'b']), Sign::join(['b', 'a']));
    }

    /** The worked example of the T-Bank acquiring documentation (request token). */
    public function test_sorted_values_reproduce_a_published_token(): void
    {
        $fields = [
            'TerminalKey' => 'MerchantTerminalKey',
            'Amount' => 19200,
            'OrderId' => '21090',
            'Description' => 'Подарочная карта на 1000 рублей',
            'Password' => 'usaf8fw8fsw21g',
            'Token' => 'ignored',
            'Receipt' => ['Email' => 'nested@example.test'],
            'Empty' => null,
        ];

        self::assertSame('0024a00af7c350a3a67ca168ce06502aa72772456662e38696d48b56ee9c97d9', hash('sha256', Sign::sortedValues($fields, [
            'Token',
        ])));
        self::assertSame('falsetrue', Sign::sortedValues(['b' => true, 'a' => false]));
    }

    public function test_sorted_pairs_order_by_key_and_skip_what_is_excluded(): void
    {
        self::assertSame('a=1&b=2', Sign::sortedPairs(['b' => 2, 'sign' => 'x', 'a' => '1', 'n' => []], '&', ['sign']));
        self::assertSame('a=1;b=2', Sign::sortedPairs(['b' => 2, 'a' => 1], ';'));
        self::assertSame('y', Sign::sortedValues(['0' => 'x', 'a' => 'y'], ['0']));
    }

    public function test_hmac_in_hex_and_base64(): void
    {
        $hex = Sign::hmac('sha256', '1700000000.{"id":"evt_1"}', 'whsec_test');

        self::assertSame('c89214b5b5da833daed6f0b8c5bb6bd58cea9022bd80ccc78230f3942d632925', $hex);
        self::assertSame(
            base64_encode((string) hex2bin($hex)),
            Sign::hmac('sha256', '1700000000.{"id":"evt_1"}', 'whsec_test', true),
        );
        self::assertSame(128, strlen(Sign::hmac('sha512', 'body', 'key')));
    }

    public function test_verify_accepts_rsa_and_ecdsa_and_refuses_everything_else(): void
    {
        $keys = [
            'rsa' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]),
            'ecdsa' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']),
        ];

        foreach ($keys as $name => $key) {
            self::assertNotFalse($key, $name);
            $public = (string) openssl_pkey_get_details($key)['key'];
            openssl_sign('payload', $signature, $key, OPENSSL_ALGO_SHA256);

            self::assertTrue(Sign::verify('payload', base64_encode($signature), $public), $name);
            self::assertFalse(Sign::verify('payload!', base64_encode($signature), $public), $name);
            self::assertFalse(Sign::verify('payload', 'not base64 ***', $public), $name);
            self::assertFalse(Sign::verify('payload', '', $public), $name);
            self::assertFalse(Sign::verify('payload', base64_encode($signature), 'not a key'), $name);
        }
    }

    public function test_equals_is_case_blind_only_for_hex_and_never_matches_an_empty_side(): void
    {
        self::assertTrue(Sign::equals('ABCDEF01', ' abcdef01 '));
        self::assertTrue(Sign::equals('abcdef01', 'ABCDEF01'));
        self::assertFalse(Sign::equals('abcdef01', 'abcdef02'));
        self::assertFalse(Sign::equals('Zm9v', 'zm9v'));
        self::assertTrue(Sign::equals('Zm9v', 'Zm9v'));
        self::assertFalse(Sign::equals('', ''));
        self::assertFalse(Sign::equals('abc', null));
    }
}
