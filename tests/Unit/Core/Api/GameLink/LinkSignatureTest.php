<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api\GameLink;

use Flute\Core\Api\GameLink\LinkCommands;
use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\FluteTestCase;

/** Request and response signing, and placeholder substitution: both are plugin-facing contracts. */
final class LinkSignatureTest extends FluteTestCase
{
    private const TOKEN = 'flute_srv_000000000000000000000000000000000000000000000000';
    private const TS = '1790000000000';
    private const NONCE = '0123456789abcdef0123456789abcdef';

    public function test_protocol_test_vector(): void
    {
        $key = LinkSignature::keyFromToken(self::TOKEN);

        self::assertSame('cbe3cc46f0b79ea16de4264ea3ab137794211a5c110fe019f61da62e1bc91e6c', $key);
        self::assertSame('198d655d2b718c74ee009a316dccfb17', LinkSignature::keyId($key));
        self::assertSame('sha256=509dbb33cb45c3632c295cbc3d9aed2784d5184729aa4210a11be4aa8aa88a29', LinkSignature::sign(
            $key,
            self::TS,
            'POST',
            '/api/v1/link/sync',
            '{}',
            self::NONCE,
        ));
    }

    public function test_verify_accepts_good_and_rejects_tampering_and_skew(): void
    {
        $key = LinkSignature::keyFromToken(self::TOKEN);
        $sig = LinkSignature::sign($key, self::TS, 'POST', '/api/v1/link/sync', '{}', self::NONCE);
        $now = (int) self::TS;

        self::assertTrue(LinkSignature::verify(
            $key,
            self::TS,
            $sig,
            'post',
            '/api/v1/link/sync',
            '{}',
            self::NONCE,
            $now,
        ));
        self::assertTrue(LinkSignature::verify(
            $key,
            self::TS,
            strtoupper($sig),
            'POST',
            '/api/v1/link/sync',
            '{}',
            self::NONCE,
            $now + 59_000,
        ));

        self::assertFalse(
            LinkSignature::verify($key, self::TS, $sig, 'POST', '/api/v1/link/sync', '{"a":1}', self::NONCE, $now),
            'body',
        );
        self::assertFalse(
            LinkSignature::verify($key, self::TS, $sig, 'POST', '/api/v1/link/events', '{}', self::NONCE, $now),
            'path',
        );
        self::assertFalse(
            LinkSignature::verify($key, self::TS, $sig, 'GET', '/api/v1/link/sync', '{}', self::NONCE, $now),
            'method',
        );
        self::assertFalse(
            LinkSignature::verify(
                hash('sha256', 'other'),
                self::TS,
                $sig,
                'POST',
                '/api/v1/link/sync',
                '{}',
                self::NONCE,
                $now,
            ),
            'key',
        );
        foreach ([60_000, -60_000] as $edge) {
            self::assertTrue(
                LinkSignature::verify(
                    $key,
                    self::TS,
                    $sig,
                    'POST',
                    '/api/v1/link/sync',
                    '{}',
                    self::NONCE,
                    $now + $edge,
                ),
                'skew edge',
            );
        }
        foreach ([60_001, -60_001] as $past) {
            self::assertFalse(
                LinkSignature::verify(
                    $key,
                    self::TS,
                    $sig,
                    'POST',
                    '/api/v1/link/sync',
                    '{}',
                    self::NONCE,
                    $now + $past,
                ),
                'skew',
            );
        }
        self::assertFalse(
            LinkSignature::verify($key, '17900000x', $sig, 'POST', '/api/v1/link/sync', '{}', self::NONCE, $now),
            'ts',
        );
        self::assertFalse(
            LinkSignature::verify($key, self::TS, '', 'POST', '/api/v1/link/sync', '{}', self::NONCE, $now),
            'empty',
        );
        self::assertFalse(
            LinkSignature::verify(
                $key,
                self::TS,
                $sig,
                'POST',
                '/api/v1/link/sync',
                '{}',
                'fedcba9876543210fedcba9876543210',
                $now,
            ),
            'nonce',
        );
        self::assertFalse(
            LinkSignature::verify($key, self::TS, $sig, 'POST', '/api/v1/link/sync', '{}', '', $now),
            'no nonce',
        );
    }

    public function test_placeholders_cover_every_id_form_and_strip_injection(): void
    {
        $steam = LinkCommands::placeholders(7, new IdentityRef('steam', '76561197960287930'), 'Bad"; kill', 5);

        self::assertSame('Bad kill', $steam['{player}']);
        self::assertSame('76561197960287930', $steam['{steamid}']);
        self::assertSame('STEAM_1:0:11101', $steam['{steam2}']);
        self::assertSame('[U:1:22202]', $steam['{steam32}']);
        self::assertSame('', $steam['{uuid}']);
        self::assertSame('5', $steam['{user_id}']);
        self::assertSame('7', $steam['{command_id}']);

        $mc = LinkCommands::placeholders(
            1,
            new IdentityRef('minecraft', '069a79f4-44e9-4726-a5be-fca90e38aaf5'),
            null,
            null,
        );
        self::assertSame('069a79f4-44e9-4726-a5be-fca90e38aaf5', $mc['{uuid}']);
        self::assertSame('069a79f4-44e9-4726-a5be-fca90e38aaf5', $mc['{player}'], 'no name → identity value');
        self::assertSame('', $mc['{steamid}']);

        self::assertSame('ab', LinkCommands::clean("a'\\`\n\x7Fb"));
    }

    public function test_response_signature_matches_the_protocol_vector(): void
    {
        self::assertSame('sha256=62e84f9e7f19ab2ae80abdd78c0f2841f5f5571eedec5f5091028e4b16a20edd', LinkSignature::signResponse(
            LinkSignature::keyFromToken(self::TOKEN),
            '0123456789abcdef0123456789abcdef',
            200,
            '{"ok":true,"data":{}}',
        ));
    }
}
