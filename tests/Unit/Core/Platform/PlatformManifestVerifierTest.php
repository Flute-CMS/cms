<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Exceptions\PackageVerificationException;
use Flute\Core\Platform\Security\PlatformManifestVerifier;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PlatformManifestVerifierTest extends FluteTestCase
{
    private const BYTES = 'these-are-the-fake-archive-bytes';

    private string $archivePath;

    /** @var array<string, string> kid => base64 secret */
    private array $secrets = [];

    private ReleaseKeys $keys;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archivePath = (string) tempnam(sys_get_temp_dir(), 'flute-manifest-');
        file_put_contents($this->archivePath, self::BYTES);

        $keys = [];
        foreach (['core-test' => 'core', 'packages-test' => 'packages'] as $kid => $scope) {
            $pair = sodium_crypto_sign_keypair();
            $this->secrets[$kid] = base64_encode(sodium_crypto_sign_secretkey($pair));
            $keys[$kid] = ['key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'scope' => $scope];
        }
        $this->keys = new ReleaseKeys($keys);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivePath);

        parent::tearDown();
    }

    public function test_a_package_signed_by_the_packages_key_passes(): void
    {
        $this->expectNotToPerformAssertions();

        $this->verifier()->verify($this->archivePath, $this->manifest(), $this->ticket());
    }

    public function test_the_engine_signed_by_the_core_key_passes(): void
    {
        $this->expectNotToPerformAssertions();

        $this->verifier()->verify(
            $this->archivePath,
            $this->manifest(slug: ReleaseSignature::CORE_SLUG, keyId: 'core-test'),
            $this->ticket(),
        );
    }

    public function test_the_packages_key_cannot_sign_the_engine(): void
    {
        $this->assertRefused('unknown signing key', $this->manifest(
            slug: ReleaseSignature::CORE_SLUG,
            keyId: 'packages-test',
        ));
    }

    public function test_the_core_key_cannot_sign_a_package(): void
    {
        $this->assertRefused('unknown signing key', $this->manifest(keyId: 'core-test'));
    }

    public function test_a_missing_archive_is_refused(): void
    {
        $this->expectException(PackageVerificationException::class);

        $this->verifier()->verify('/nonexistent/path.zip', $this->manifest(), $this->ticket());
    }

    public function test_a_tampered_archive_fails_the_manifest_checksum(): void
    {
        $manifest = $this->manifest();
        file_put_contents($this->archivePath, self::BYTES . 'tampered');

        $this->assertRefused('sha256 mismatch against manifest', $manifest);
    }

    public function test_a_ticket_for_other_bytes_is_refused(): void
    {
        $this->assertRefused(
            'sha256 mismatch against ticket',
            $this->manifest(),
            ['sha256' => str_repeat('a', 64)] + $this->ticket(),
        );
    }

    public function test_a_wrong_size_is_refused(): void
    {
        $this->assertRefused('size mismatch against manifest', ['artifact_size_bytes' => 1] + $this->manifest());
        $this->assertRefused('size mismatch against ticket', $this->manifest(), ['size_bytes' => 1] + $this->ticket());
    }

    #[DataProvider('signedFields')]
    public function test_a_signed_field_changed_after_signing_fails_the_signature(string $field, string $value): void
    {
        $this->assertRefused('signature verification failed', [$field => $value] + $this->manifest());
    }

    public static function signedFields(): iterable
    {
        yield ['version', '1.0.1'];
        yield ['channel', 'beta'];
        yield ['manifest_sha256', str_repeat('c', 64)];
    }

    public function test_a_manifest_without_its_inner_hash_is_refused(): void
    {
        $manifest = $this->manifest();
        unset($manifest['manifest_sha256']);

        $this->assertRefused('manifest hash missing', $manifest);
    }

    public function test_an_unknown_or_missing_key_id_is_refused(): void
    {
        $manifest = $this->manifest();
        $this->assertRefused('unknown signing key', ['signing_key_id' => 'nobody'] + $manifest);

        unset($manifest['signing_key_id']);
        $this->assertRefused('unknown signing key', $manifest);
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed>|null $ticket
     */
    private function assertRefused(string $message, array $manifest, ?array $ticket = null): void
    {
        try {
            $this->verifier()->verify($this->archivePath, $manifest, $ticket ?? $this->ticket());
            self::fail('expected a refusal: ' . $message);
        } catch (PackageVerificationException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    private function verifier(): PlatformManifestVerifier
    {
        return new PlatformManifestVerifier($this->keys);
    }

    /** @return array<string, mixed> */
    private function manifest(string $slug = 'demo', string $keyId = 'packages-test'): array
    {
        $sha = hash('sha256', self::BYTES);
        $size = strlen(self::BYTES);
        $manifestSha = str_repeat('b', 64);

        return [
            'sha256' => $sha,
            'artifact_size_bytes' => $size,
            'manifest_sha256' => $manifestSha,
            'signing_key_id' => $keyId,
            'slug' => $slug,
            'version' => '1.0.0',
            'channel' => 'stable',
            'signature' => ReleaseSignature::sign(
                ReleaseSignature::canonical($slug, '1.0.0', 'stable', $sha, $size, $manifestSha),
                $this->secrets[$keyId],
            ),
        ];
    }

    /** @return array{sha256: string, size_bytes: int} */
    private function ticket(): array
    {
        return ['sha256' => hash('sha256', self::BYTES), 'size_bytes' => strlen(self::BYTES)];
    }
}
