<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Security\PackageSignatureVerifier;
use Flute\Tests\Support\FluteTestCase;

final class PackageSignatureVerifierTest extends FluteTestCase
{
    private string $canonical;

    /** @var array{0:string,1:string} [publicKeyBase64, secretKeyRaw] */
    private array $keypair;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('sodium_crypto_sign_keypair')) {
            self::markTestSkipped('libsodium is not available.');
        }

        $pair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($pair));
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $this->keypair = [$publicKey, $secretKey];

        $this->canonical = PackageSignatureVerifier::canonical(
            'example',
            '1.0.0',
            'stable',
            str_repeat('ab', 32),
            1024,
        );
    }

    private function signCanonical(): string
    {
        [, $secretKey] = $this->keypair;

        return base64_encode(sodium_crypto_sign_detached($this->canonical, $secretKey));
    }

    public function test_valid_signature_passes(): void
    {
        [$publicKey] = $this->keypair;
        $signature = $this->signCanonical();

        $verifier = new PackageSignatureVerifier();

        self::assertTrue($verifier->verifyCanonical($signature, $this->canonical, $publicKey));
    }

    public function test_tampered_text_fails(): void
    {
        [$publicKey] = $this->keypair;
        $signature = $this->signCanonical();

        $this->canonical .= '0';

        $verifier = new PackageSignatureVerifier();

        self::assertFalse($verifier->verifyCanonical($signature, $this->canonical, $publicKey));
    }

    public function test_wrong_key_fails(): void
    {
        $signature = $this->signCanonical();

        $otherPair = sodium_crypto_sign_keypair();
        $wrongPublicKey = base64_encode(sodium_crypto_sign_publickey($otherPair));

        $verifier = new PackageSignatureVerifier();

        self::assertFalse($verifier->verifyCanonical($signature, $this->canonical, $wrongPublicKey));
    }

    public function test_malformed_base64_signature_fails_closed(): void
    {
        [$publicKey] = $this->keypair;

        $verifier = new PackageSignatureVerifier();

        self::assertFalse($verifier->verifyCanonical('!!!not base64!!!', $this->canonical, $publicKey));
        self::assertFalse($verifier->verifyCanonical('', $this->canonical, $publicKey));
    }

    public function test_malformed_base64_public_key_fails_closed(): void
    {
        $signature = $this->signCanonical();

        $verifier = new PackageSignatureVerifier();

        self::assertFalse($verifier->verifyCanonical($signature, $this->canonical, '@@@bad-key@@@'));
        self::assertFalse($verifier->verifyCanonical($signature, $this->canonical, ''));
    }

    public function test_wrong_length_key_fails_closed(): void
    {
        $signature = $this->signCanonical();
        // Valid base64, but decodes to wrong byte length for an Ed25519 key.
        $shortKey = base64_encode('too-short');

        $verifier = new PackageSignatureVerifier();

        self::assertFalse($verifier->verifyCanonical($signature, $this->canonical, $shortKey));
    }
}
