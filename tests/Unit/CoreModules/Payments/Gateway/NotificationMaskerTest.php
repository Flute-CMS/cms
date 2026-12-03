<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewaySettings;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\Support\NotificationMasker;
use Flute\Tests\Support\FluteTestCase;

/** What may reach the notification journal: nothing that lets anyone pay, sign or log in. */
final class NotificationMaskerTest extends FluteTestCase
{
    private const SECRET = 'sk_live/Zq+7=x&y"z';

    public function test_secret_setting_values_are_removed_in_every_encoding(): void
    {
        $masker = $this->masker();

        $json = $masker->body((string) json_encode(['order' => 'tx_1', 'note' => 'echo ' . self::SECRET]));
        $form = $masker->body('order=tx_1&note=' . urlencode('echo ' . self::SECRET));
        $text = $masker->body(
            '<n>' . self::SECRET . '</n> ' . rawurlencode(self::SECRET) . ' ' . base64_encode(self::SECRET),
        );

        foreach ([$json, $form, $text] as $masked) {
            self::assertStringNotContainsString(self::SECRET, $masked);
            self::assertStringNotContainsString(urlencode(self::SECRET), $masked);
            self::assertStringNotContainsString(rawurlencode(self::SECRET), $masked);
            self::assertStringNotContainsString(trim((string) json_encode(self::SECRET), '"'), $masked);
            self::assertStringNotContainsString(base64_encode(self::SECRET), $masked);
        }

        self::assertStringContainsString('tx_1', $json);
        self::assertStringContainsString('tx_1', $form);
    }

    public function test_only_secret_fields_are_removed_by_value(): void
    {
        self::assertStringContainsString('shop-77', $this->masker()->body('{"merchant":"shop-77"}'));
    }

    public function test_values_under_secret_looking_keys_are_replaced(): void
    {
        $masked = $this->masker()->body((string) json_encode([
            'SIGN' => 'abcdef0123',
            'data' => ['access_token' => 'tok_1', 'cvv' => '123', 'CVC2' => 456, 'api_key' => ['nested' => 'deep-1']],
            'password' => 'hunter2',
            'amount' => '42.00',
        ]));

        foreach (['abcdef0123', 'tok_1', '"123"', '456', 'deep-1', 'hunter2'] as $leak) {
            self::assertStringNotContainsString($leak, $masked);
        }

        self::assertStringContainsString('42.00', $masked);

        $form = $this->masker()->body('MERCHANT_ORDER_ID=77&SIGN=abcdef0123&token=tok_1&AMOUNT=42.00');
        self::assertSame('MERCHANT_ORDER_ID=77&SIGN=%2A%2A%2A&token=%2A%2A%2A&AMOUNT=42.00', $form);

        $xml = $this->masker()->body('<r><signature>abcdef0123</signature><sum>42.00</sum></r>');
        self::assertSame('<r><signature>***</signature><sum>42.00</sum></r>', $xml);
    }

    public function test_card_numbers_keep_at_most_the_last_four_digits(): void
    {
        $masked = $this->masker()->body((string) json_encode([
            'pan' => '4111111111111111',
            'card' => '411111******1111',
            'text' => 'paid with 5555 5555 5555 4444 today',
            'number' => 4242424242424242,
            'order' => '123456789012',
        ]));

        self::assertStringNotContainsString('411111', $masked);
        self::assertStringNotContainsString('5555', $masked);
        self::assertStringNotContainsString('424242', $masked);
        self::assertStringContainsString('1111', $masked);
        self::assertStringContainsString('4444', $masked);
        self::assertStringContainsString('123456789012', $masked, 'a 12-digit invoice number is not a card');
    }

    public function test_emails_and_phones_are_kept_only_in_part(): void
    {
        $masked = $this->masker()->body((string) json_encode([
            'email' => 'john.doe@example.com',
            'phone' => '79161234567',
            'note' => 'call +7 (916) 123-45-67',
        ]));

        self::assertStringNotContainsString('john.doe', $masked);
        self::assertStringContainsString('j***@example.com', $masked);
        self::assertStringNotContainsString('79161234567', $masked);
        self::assertStringNotContainsString('123-45', $masked);
        self::assertStringContainsString('67', $masked);
    }

    public function test_credential_and_signature_headers_are_replaced(): void
    {
        $headers = json_decode($this->masker()->headers([
            'authorization' => 'Bearer abc',
            'cookie' => 'sid=1',
            'stripe-signature' => 't=1,v1=ab',
            'x-api-key' => 'k-1',
            'x-echo' => self::SECRET,
            'content-type' => 'application/json',
        ]), true);

        self::assertSame('***', $headers['authorization']);
        self::assertSame('***', $headers['cookie']);
        self::assertSame('***', $headers['stripe-signature']);
        self::assertSame('***', $headers['x-api-key']);
        self::assertStringNotContainsString(self::SECRET, $headers['x-echo']);
        self::assertSame('application/json', $headers['content-type']);
    }

    public function test_body_is_masked_before_it_is_cut_to_the_limit(): void
    {
        $body = str_repeat('a', NotificationMasker::MAX_BODY - 5) . self::SECRET . str_repeat('b', 50_000);

        $masked = $this->masker()->body($body);

        self::assertLessThanOrEqual(NotificationMasker::MAX_BODY, strlen($masked));
        self::assertStringNotContainsString(substr(self::SECRET, 0, 5), $masked);
    }

    public function test_snapshot_of_a_notification_uses_the_fields_when_the_body_is_empty(): void
    {
        $notification = new Notification(
            NotificationKind::Webhook,
            'GET',
            '',
            ['X-Sign' => 'abc', 'User-Agent' => 'gw/1'],
            ['tx' => 'tx_1', 'sign' => 'abcdef'],
            [],
            '198.51.100.7',
        );

        $snapshot = $this->masker()->snapshot($notification);

        self::assertSame('GET', $snapshot['http_method']);
        self::assertSame('198.51.100.7', $snapshot['ip']);
        self::assertSame('tx=tx_1&sign=%2A%2A%2A', $snapshot['body']);
        self::assertSame(['x-sign' => '***', 'user-agent' => 'gw/1'], json_decode($snapshot['headers'], true));
    }

    public function test_json_escaped_secret_in_a_plain_text_body_is_removed(): void
    {
        self::assertSame(' log *** end', $this->masker()->body(' log sk_live\/Zq+7=x&y\"z end'));
        self::assertSame('log *** end', $this->masker()->body('log sk_live/Zq+7=x&y\"z end'));
    }

    public function test_a_secret_that_contains_a_shorter_one_is_removed_whole(): void
    {
        self::assertSame('v *** w', ( new NotificationMasker(['abc', 'abcdef']) )->body('v abcdef w'));
    }

    public function test_a_secret_is_found_by_its_field_type_or_by_its_name(): void
    {
        $masker = NotificationMasker::for(
            GatewayDefinition::make('FakeNative')->fields(Field::secret('pin'), Field::text('merchant_password')),
            new GatewaySettings(['pin' => 'pin-9137', 'merchant_password' => 'pw-5521']),
        );

        self::assertSame('a *** b ***', $masker->body('a pin-9137 b pw-5521'));
    }

    public function test_a_secret_that_is_not_valid_utf8_does_not_break_the_masker(): void
    {
        self::assertSame('a *** b', ( new NotificationMasker(["\xff\xfe", 'tok-1']) )->body('a tok-1 b'));
    }

    public function test_snapshot_of_a_body_carries_the_masked_query_and_cuts_its_columns(): void
    {
        $snapshot = $this->masker()->snapshot(
            new Notification(
                NotificationKind::Webhook,
                'DELETE',
                '{"a":1}',
                [],
                ['sign' => 's1', 'tx' => 't'],
                [],
                str_repeat('1', 46),
            ),
        );

        self::assertSame('DELE', $snapshot['http_method']);
        self::assertSame(str_repeat('1', 45), $snapshot['ip']);
        self::assertSame("{\"a\":1}\n?sign=%2A%2A%2A&tx=t", $snapshot['body']);

        self::assertSame(
            '{"a":1}',
            $this->masker()->snapshot(new Notification(NotificationKind::Webhook, 'POST', '{"a":1}'))['body'],
        );
    }

    public function test_bodies_keep_their_shape_and_only_the_masked_parts_change(): void
    {
        $masker = $this->masker();

        self::assertSame('', $masker->body(''));
        self::assertSame('{"a":"b"}', $masker->body('  {"a": "b"}'));
        self::assertSame('[{"sign":"***"}]', $masker->body('[{"sign": "abc"}]'));
        self::assertSame(
            '{"url":"https://x/y","name":"Жора","amount":4200,"pan":null,"card":true}',
            $masker->body('{"url":"https://x/y","name":"Жора","amount":4200,"pan":null,"card":true}'),
        );
        self::assertSame('status: paid; sign: ***', $masker->body('status: paid; sign: abc'));
        self::assertSame('a=1&flag', $masker->body('a=1&flag'));
        self::assertSame('redirect=a%3Db', $masker->body('redirect=a=b'));
        self::assertSame('token=*** def', $masker->body('token=abc def'));
    }

    public function test_cards_and_phones_keep_exactly_their_last_digits(): void
    {
        $masker = $this->masker();

        self::assertSame(
            '{"pan":"***1111","card_no":"***","card_number":"***4242","phone":"***67","a":{"pan":"***2345"}}',
            $masker->body(
                '{"pan":"4111111111111111","card_no":"1234","card_number":4242424242424242,"phone":79161234567,"a":{"pan":"12345"}}',
            ),
        );
        self::assertSame('paid with ************4444 today', $masker->body('paid with 5555 5555 5555 4444 today'));
        self::assertSame('call +***67', $masker->body('call +7 (916) 123-45-67'));
    }

    public function test_body_cut_keeps_the_start_and_whole_characters(): void
    {
        $masked = $this->masker()->body('HEAD' . str_repeat('ж', NotificationMasker::MAX_BODY));

        self::assertStringStartsWith('HEAD', $masked);
        self::assertSame(NotificationMasker::MAX_BODY, strlen($masked));
        self::assertTrue(mb_check_encoding($masked, 'UTF-8'));

        $odd = $this->masker()->body('HEADx' . str_repeat('ж', NotificationMasker::MAX_BODY));
        self::assertSame(NotificationMasker::MAX_BODY - 1, strlen($odd));
        self::assertTrue(mb_check_encoding($odd, 'UTF-8'));
    }

    public function test_headers_are_kept_as_written_and_capped_in_number(): void
    {
        $masker = $this->masker();

        self::assertSame('{"content-type":"application/json","x-name":"Жора/1"}', $masker->headers([
            'content-type' => 'application/json',
            'x-name' => 'Жора/1',
        ]));
        self::assertSame('{}', $masker->headers([]));

        $many = [];
        for ($i = 0; $i < 60; $i++) {
            $many['x-h' . $i] = 'v';
        }
        self::assertCount(50, (array) json_decode($masker->headers($many), true));
    }

    public function test_legacy_settings_named_like_a_secret_are_removed_by_value(): void
    {
        $masker = NotificationMasker::forLegacy([
            'merchant_secret' => '',
            'secretKey' => 'sec-4401',
            'publicKey' => 'pub-4402',
            'shop' => 'shop-4403',
            'api_token' => 7781,
            'password' => ['nested-4404'],
        ]);

        self::assertSame(
            '*** pub-4402 shop-4403 *** nested-4404',
            $masker->body('sec-4401 pub-4402 shop-4403 7781 nested-4404'),
        );
    }

    public function test_signature_inside_a_string_carrying_json_or_a_form_is_replaced(): void
    {
        $json = $this->masker()->body((string) json_encode([
            'data' => (string) json_encode(['signature' => 'sig-9911', 'order' => 'tx_9']),
        ]));
        $form = $this->masker()->body('data=' . urlencode('sign=sig-9912&order=tx_9'));

        self::assertStringNotContainsString('sig-9911', $json);
        self::assertStringNotContainsString('sig-9912', $form);
        self::assertStringContainsString('tx_9', $json);
        self::assertStringContainsString('tx_9', $form);
    }

    public function test_flags_and_short_values_named_like_a_secret_do_not_wipe_the_body(): void
    {
        $native = NotificationMasker::for(
            GatewayDefinition::make('FakeNative')->fields(
                Field::toggle('sign_requests'),
                Field::select('hash_algo', ['md5' => 'md5']),
            ),
            new GatewaySettings(['sign_requests' => '1', 'hash_algo' => 'md5']),
        );
        $legacy = NotificationMasker::forLegacy(['sign_requests' => true, 'hash_mode' => '1', 'sha_version' => 256]);

        self::assertSame('order=101&amount=100', $native->body('order=101&amount=100'));
        self::assertSame('order=101&amount=100&v=256', $legacy->body('order=101&amount=100&v=256'));
    }

    private function masker(): NotificationMasker
    {
        return NotificationMasker::for(
            GatewayDefinition::make('FakeNative')->fields(Field::text('merchant'), Field::secret('apiKey')),
            new GatewaySettings(['merchant' => 'shop-77', 'apiKey' => self::SECRET]),
        );
    }
}
