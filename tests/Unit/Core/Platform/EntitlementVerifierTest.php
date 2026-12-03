<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use DateTimeImmutable;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Security\EntitlementState;
use Flute\Core\Platform\Security\EntitlementVerifier;
use Flute\Tests\Support\FluteTestCase;

final class EntitlementVerifierTest extends FluteTestCase
{
    private string $secret;

    /** @var array<string, string> */
    private array $keys;

    protected function setUp(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->keys = ['k1' => base64_encode(sodium_crypto_sign_publickey($pair))];
    }

    public function test_a_good_signature_returns_the_payload(): void
    {
        $payload = EntitlementVerifier::verify($this->envelope(['seq' => 5]), $this->keys, 'inst-1', 4);

        self::assertSame('pro', $payload['plan']);
        self::assertSame(5, $payload['seq']);
    }

    public function test_an_equal_seq_is_accepted(): void
    {
        self::assertSame(
            4,
            EntitlementVerifier::verify($this->envelope(['seq' => 4]), $this->keys, 'inst-1', 4)['seq'],
        );
    }

    public function test_a_tampered_payload_fails(): void
    {
        $envelope = $this->envelope();
        $envelope['payload'] = base64_encode(str_replace(
            'pro',
            'max',
            (string) base64_decode($envelope['payload'], true),
        ));

        $this->expectReason('entitlements.bad_signature', $envelope);
    }

    public function test_a_signature_by_another_key_fails(): void
    {
        $other = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
        $this->expectReason('entitlements.bad_signature', $this->envelope([], $other));
    }

    public function test_an_unknown_kid_and_an_unsigned_answer_fail(): void
    {
        $this->expectReason('entitlements.unknown_key', ['kid' => 'k9'] + $this->envelope());
        $this->expectReason('entitlements.unsigned', ['plan' => 'pro']);
        $this->expectReason('entitlements.unsigned', null);
        $this->expectReason('entitlements.bad_signature', ['sig' => base64_encode('short')] + $this->envelope());
    }

    public function test_another_installation_is_refused(): void
    {
        $this->expectReason('entitlements.wrong_installation', $this->envelope(['installation_id' => 'inst-2']));
        $this->expectReason('entitlements.wrong_installation', $this->envelope(), installationId: null);
    }

    public function test_a_lower_seq_is_a_rollback(): void
    {
        $this->expectReason('entitlements.rollback', $this->envelope(['seq' => 3]), storedSeq: 4);
    }

    public function test_missing_or_inverted_dates_are_malformed(): void
    {
        $this->expectReason('entitlements.malformed', $this->envelope(['expires_at' => null]));
        $this->expectReason('entitlements.malformed', $this->envelope(['grace_until' => '2026-10-01T00:00:00Z']));
    }

    public function test_state_is_active_then_grace_then_expired(): void
    {
        $payload = ['expires_at' => '2026-11-01T00:00:00Z', 'grace_until' => '2026-11-15T00:00:00Z'];

        self::assertSame(EntitlementState::Active, EntitlementVerifier::state(
            $payload,
            new DateTimeImmutable('2026-10-31'),
        ));
        self::assertSame(EntitlementState::Grace, EntitlementVerifier::state(
            $payload,
            new DateTimeImmutable('2026-11-10'),
        ));
        self::assertSame(EntitlementState::Expired, EntitlementVerifier::state(
            $payload,
            new DateTimeImmutable('2026-11-16'),
        ));
        self::assertSame(EntitlementState::None, EntitlementVerifier::state([], new DateTimeImmutable()));
    }

    /** @param array<string, mixed> $override */
    private function envelope(array $override = [], ?string $secret = null): array
    {
        $payload = (string) json_encode(
            $override
            + [
                'installation_id' => 'inst-1',
                'plan' => 'pro',
                'modules' => [],
                'issued_at' => '2026-10-25T00:00:00Z',
                'expires_at' => '2026-11-01T00:00:00Z',
                'grace_until' => '2026-11-15T00:00:00Z',
                'seq' => 4,
            ],
        );

        return [
            'kid' => 'k1',
            'payload' => base64_encode($payload),
            'sig' => base64_encode(sodium_crypto_sign_detached($payload, $secret ?? $this->secret)),
        ];
    }

    private function expectReason(
        string $code,
        mixed $envelope,
        ?string $installationId = 'inst-1',
        int $storedSeq = 0,
    ): void {
        try {
            EntitlementVerifier::verify($envelope, $this->keys, $installationId, $storedSeq);
            self::fail('Expected ' . $code);
        } catch (PlatformException $e) {
            self::assertSame($code, $e->envelopeCode());
        }
    }
}
