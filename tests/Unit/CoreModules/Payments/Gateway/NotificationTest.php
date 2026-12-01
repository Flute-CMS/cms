<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Request;

final class NotificationTest extends FluteTestCase
{
    public function test_the_webhook_path_tail_reaches_the_driver_only_when_it_is_a_plain_word(): void
    {
        $request = Request::create('/api/payments/Demo/webhook/confirm', 'POST', content: '{}');
        self::assertSame('', Notification::fromRequest($request, NotificationKind::Webhook)->action);

        $request->attributes->set(Notification::ACTION, 'confirm');
        self::assertSame('confirm', Notification::fromRequest($request, NotificationKind::Webhook)->action);

        $request->attributes->set(Notification::ACTION, '../admin');
        self::assertSame('', Notification::fromRequest($request, NotificationKind::Webhook)->action);
    }

    public function test_the_raw_query_keeps_repeated_keys_the_parsed_one_collapses(): void
    {
        $request = Request::create('/api/payments/Demo/webhook?status=failed&status=success&a=1+2', 'GET');
        $notification = Notification::fromRequest($request, NotificationKind::Webhook);

        self::assertSame('status=failed&status=success&a=1+2', $notification->rawQuery());
        self::assertSame('success', $notification->query('status'));
    }

    public function test_raw_body_is_kept_byte_for_byte(): void
    {
        $raw = "{\"a\" :1,\n \"b\":\"\\u00e9\"} ";
        $request = Request::create('/hook?x=1', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $raw);

        $notification = Notification::fromRequest($request, NotificationKind::Webhook);

        self::assertSame($raw, $notification->raw());
        self::assertSame(['a' => 1, 'b' => 'é'], $notification->json());
        self::assertSame($raw, $notification->raw());
        self::assertSame('POST', $notification->method);
        self::assertSame(NotificationKind::Webhook, $notification->kind);
        self::assertSame('1', $notification->query('x'));
    }

    public function test_input_reads_form_then_query_and_only_scalars(): void
    {
        $request = Request::create('/hook?AMOUNT=1&q=2', 'POST', ['AMOUNT' => '10.00', 'arr' => ['x']]);
        $notification = Notification::fromRequest($request, NotificationKind::Webhook);

        self::assertSame('10.00', $notification->input('AMOUNT'));
        self::assertSame('2', $notification->input('q'));
        self::assertNull($notification->input('arr'));
        self::assertSame('d', $notification->input('missing', 'd'));
        self::assertNull($notification->query('missing'));
    }

    public function test_get_notification_reads_the_query(): void
    {
        $notification = Notification::fromRequest(Request::create('/hook?data=abc', 'GET'), NotificationKind::Webhook);

        self::assertSame('GET', $notification->method);
        self::assertSame('abc', $notification->input('data'));
    }

    public function test_headers_are_case_insensitive_and_split_into_pairs(): void
    {
        $notification = $this->make(headers: ['Stripe-Signature' => 't=1700000000, v1=ab=cd,broken']);

        self::assertSame('t=1700000000, v1=ab=cd,broken', $notification->header('stripe-signature'));
        self::assertSame(['t' => '1700000000', 'v1' => 'ab=cd'], $notification->headerPairs('STRIPE-SIGNATURE'));
        self::assertSame([], $notification->headerPairs('X-Missing'));
        self::assertNull($notification->header('X-Missing'));
    }

    public function test_non_json_body_is_invalid(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make(raw: 'a=b')->json();
    }

    public function test_xml_is_parsed_and_doctype_is_refused(): void
    {
        self::assertSame('7', (string) $this->make(raw: '<r><id>7</id></r>')->xml()->id);

        $this->expectException(InvalidNotification::class);

        $this->make(raw: '<!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><r>&x;</r>')->xml();
    }

    public function test_doctype_hidden_from_a_byte_search_is_refused_after_parsing(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE r [<!ENTITY x "expanded">]><r><id>&x;</id></r>';
        $utf16 = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        self::assertStringNotContainsString('<!DOCTYPE', $utf16, 'the byte filter cannot see it');

        $this->expectException(InvalidNotification::class);

        $this->make(raw: $utf16)->xml();
    }

    public function test_utf16_xml_without_a_doctype_is_still_parsed(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><r><id>7</id></r>';

        self::assertSame(
            '7',
            (string) $this->make(raw: "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8'))->xml()->id,
        );
    }

    public function test_broken_xml_is_invalid(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make(raw: '<r><id>')->xml();
    }

    public function test_signature_passes_for_equal_values_and_hex_in_any_case(): void
    {
        $notification = $this->make();

        $notification->requireSignature('ABCDEF0123', 'abcdef0123');
        $notification->requireSignature('c2lnbmF0dXJl', 'c2lnbmF0dXJl');

        $this->expectNotToPerformAssertions();
    }

    public function test_wrong_signature_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireSignature('abcdef', 'abcde0');
    }

    public function test_base64_signature_is_case_sensitive(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireSignature('c2lnbmF0dXJl', 'C2LNBMF0DXJL');
    }

    public function test_missing_signature_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireSignature('abcdef', null);
    }

    public function test_empty_expected_signature_never_matches_an_empty_actual_one(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireSignature('', '');
    }

    public function test_ip_allowlist_accepts_exact_cidr_and_ipv6(): void
    {
        $this->make(ip: '168.119.157.136')->requireIp(['168.119.157.136']);
        $this->make(ip: '10.1.2.3')->requireIp(['192.168.0.0/16', '10.0.0.0/8']);
        $this->make(ip: '2001:db8::1')->requireIp(['2001:db8::/32']);

        $this->expectNotToPerformAssertions();
    }

    public function test_ip_outside_the_allowlist_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make(ip: '203.0.113.9')->requireIp(['168.119.157.136', '10.0.0.0/8', '2001:db8::/32']);
    }

    public function test_unknown_ip_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make(ip: '')->requireIp(['0.0.0.0/0']);
    }

    public function test_fresh_timestamp_passes(): void
    {
        $this->make()->requireFresh(time() - 200);
        $this->make()->requireFresh(time() + 5, 10);

        $this->expectNotToPerformAssertions();
    }

    public function test_stale_timestamp_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireFresh(time() - 301);
    }

    public function test_zero_timestamp_is_refused(): void
    {
        $this->expectException(InvalidNotification::class);

        $this->make()->requireFresh(0);
    }

    public function test_a_timestamp_exactly_at_the_window_edge_still_passes(): void
    {
        // Retried until the clock did not tick during the call, so the edge is exact.
        do {
            $now = time();
            try {
                $this->make()->requireFresh($now - 300);
                $passed = true;
            } catch (InvalidNotification) {
                $passed = false;
            }
        } while (time() !== $now);

        self::assertTrue($passed);
    }

    public function test_an_action_with_anything_after_the_plain_word_is_dropped(): void
    {
        $request = Request::create('/api/payments/Demo/webhook/confirm', 'POST', content: '{}');
        $request->attributes->set(Notification::ACTION, 'confirm/../admin');

        self::assertSame('', Notification::fromRequest($request, NotificationKind::Webhook)->action);
    }

    public function test_a_request_without_a_client_address_has_an_empty_ip(): void
    {
        $request = Request::create('/hook', 'POST', content: '{}');
        $request->server->remove('REMOTE_ADDR');

        self::assertSame('', Notification::fromRequest($request, NotificationKind::Webhook)->ip());
    }

    public function test_numbers_in_fields_and_headers_are_read_as_strings(): void
    {
        $notification = new Notification(
            NotificationKind::Webhook,
            'POST',
            '',
            [7 => 'seven', 'X-Count' => 3],
            ['q' => 2],
            ['f' => 1],
        );

        self::assertSame('1', $notification->input('f'));
        self::assertSame('2', $notification->input('q'));
        self::assertSame('2', $notification->query('q'));
        self::assertSame('3', $notification->header('x-count'));
        self::assertSame('seven', $notification->header('7'));
    }

    public function test_header_pairs_are_trimmed_and_a_blank_name_is_skipped(): void
    {
        self::assertSame(['t' => '1'], $this->make(headers: ['X-Sig' => ' t = 1 , =x'])->headerPairs('X-Sig'));
    }

    public function test_parsing_xml_leaves_the_libxml_error_state_as_it_found_it(): void
    {
        $previous = libxml_use_internal_errors();

        try {
            foreach ([false, true] as $internal) {
                libxml_use_internal_errors($internal);
                libxml_clear_errors();

                try {
                    $this->make(raw: '<r><id>')->xml();
                    self::fail('broken XML must be refused');
                } catch (InvalidNotification) {
                    self::assertSame($internal, libxml_use_internal_errors());
                    self::assertSame([], libxml_get_errors());
                }
            }
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    /** @param array<string, string> $headers */
    private function make(string $raw = '', array $headers = [], string $ip = '127.0.0.1'): Notification
    {
        return new Notification(NotificationKind::Webhook, 'POST', $raw, $headers, [], [], $ip);
    }
}
