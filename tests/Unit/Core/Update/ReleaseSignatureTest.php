<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Security\ReleaseSignature;
use PHPUnit\Framework\TestCase;

final class ReleaseSignatureTest extends TestCase
{
    public function test_the_canonical_string_is_exact_with_lowercase_hashes(): void
    {
        self::assertSame(
            "flute-sig-v2\nflute-core\n2.0.1\nstable\n" . str_repeat('a', 64) . "\n123\n" . str_repeat('b', 64),
            ReleaseSignature::canonical('flute-core', '2.0.1', 'stable', str_repeat('A', 64), 123, str_repeat('B', 64)),
        );
    }

    public function test_a_signature_verifies_its_own_string_and_nothing_else(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $public = base64_encode(sodium_crypto_sign_publickey($pair));
        $canonical = ReleaseSignature::canonical(
            'flute-core',
            '2.0.1',
            'stable',
            str_repeat('a', 64),
            1,
            str_repeat('b', 64),
        );

        $signature = ReleaseSignature::sign($canonical, $secret);

        self::assertTrue(ReleaseSignature::verify($canonical, $signature, $public));
        self::assertFalse(ReleaseSignature::verify(str_replace('2.0.1', '2.0.2', $canonical), $signature, $public));
        self::assertFalse(ReleaseSignature::verify($canonical, 'not base64!', $public));
        self::assertFalse(ReleaseSignature::verify($canonical, $signature, base64_encode(str_repeat("\0", 32))));
    }
}
