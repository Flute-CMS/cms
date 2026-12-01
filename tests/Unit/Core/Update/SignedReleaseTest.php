<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class SignedReleaseTest extends TestCase
{
    private string $dir;

    private string $coreSecret;

    private string $packagesSecret;

    private ReleaseKeys $keys;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-signed-' . bin2hex(random_bytes(6));
        mkdir($this->dir);

        $core = sodium_crypto_sign_keypair();
        $packages = sodium_crypto_sign_keypair();
        $this->coreSecret = base64_encode(sodium_crypto_sign_secretkey($core));
        $this->packagesSecret = base64_encode(sodium_crypto_sign_secretkey($packages));
        $this->keys = new ReleaseKeys([
            'core-test' => ['key' => base64_encode(sodium_crypto_sign_publickey($core)), 'scope' => 'core'],
            'packages-test' => ['key' => base64_encode(sodium_crypto_sign_publickey($packages)), 'scope' => 'packages'],
        ]);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function test_a_signed_archive_gives_back_its_manifest(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $manifest = ( new SignedRelease($this->keys) )->verify($zip, $this->sidecar($zip));

        self::assertSame('2.0.1', $manifest->version);
    }

    public function test_a_manifest_serialized_another_way_still_verifies(): void
    {
        $zip = $this->archive(json_encode(
            array_reverse(self::manifest(), true),
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR,
        ));

        self::assertSame('stable', ( new SignedRelease($this->keys) )->verify($zip, $this->sidecar($zip))->channel);
    }

    public function test_a_changed_byte_of_the_archive_fails_on_its_hash(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));
        $sidecar = $this->sidecar($zip);
        $bytes = (string) file_get_contents($zip);
        $bytes[10] = $bytes[10] === 'x' ? 'y' : 'x';
        file_put_contents($zip, $bytes);

        $this->assertRefused('sha256', $zip, $sidecar);
    }

    public function test_a_wrong_size_fails(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('size', $zip, ['size' => (int) filesize($zip) + 1] + $this->sidecar($zip));
    }

    public function test_an_unknown_key_fails(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('unknown_key', $zip, ['signing_key_id' => 'nobody'] + $this->sidecar($zip));
    }

    public function test_the_packages_key_cannot_sign_the_engine(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('scope', $zip, $this->sidecar($zip, $this->packagesSecret, 'packages-test'));
    }

    public function test_a_package_archive_is_not_an_engine_release(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused(
            'slug',
            $zip,
            $this->sidecar($zip, $this->packagesSecret, 'packages-test', slug: 'some-module'),
        );
    }

    public function test_a_signature_by_another_key_fails(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));

        $this->assertRefused('signature', $zip, $this->sidecar($zip, $other));
    }

    public function test_a_signed_sidecar_with_a_changed_field_fails_on_the_signature(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('signature', $zip, ['channel' => 'beta'] + $this->sidecar($zip));
    }

    public function test_an_archive_without_a_manifest_fails(): void
    {
        $zip = $this->archive(null);

        $this->assertRefused('manifest_missing', $zip, $this->sidecar($zip, manifestSha: str_repeat('0', 64)));
    }

    public function test_an_invalid_manifest_fails(): void
    {
        $zip = $this->archive('{"format":1}');

        $this->assertRefused(
            'manifest_invalid',
            $zip,
            $this->sidecar($zip, manifestSha: hash('sha256', '{"format":1}')),
        );
    }

    public function test_a_manifest_the_signature_does_not_cover_fails(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('manifest_mismatch', $zip, $this->sidecar($zip, manifestSha: str_repeat('e', 64)));
    }

    public function test_a_manifest_of_another_version_fails(): void
    {
        $inner = ['version' => '2.0.2'] + self::manifest();
        $zip = $this->archive(json_encode($inner, JSON_THROW_ON_ERROR));

        $this->assertRefused(
            'manifest_mismatch',
            $zip,
            $this->sidecar($zip, manifestSha: ReleaseManifest::fromArray($inner)->sha256()),
        );
    }

    public function test_a_malformed_sidecar_fails(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));

        $this->assertRefused('sidecar', $zip, ['format' => 1] + $this->sidecar($zip));
        $this->assertRefused('sidecar', $zip, ['size' => '12'] + $this->sidecar($zip));
    }

    public function test_a_missing_archive_fails(): void
    {
        $this->assertRefused('unreadable', $this->dir . '/none.zip', ['size' => 1] + $this->sidecar(__FILE__));
    }

    public function test_the_sign_script_writes_a_sidecar_that_verifies(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));
        file_put_contents($this->dir . '/key.secret', $this->coreSecret);

        [$code, $output] = $this->sign($zip, 'core-test', $this->dir . '/key.secret');

        self::assertSame(0, $code, $output);
        $sidecar = json_decode((string) file_get_contents($zip . '.sig.json'), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('2.0.1', ( new SignedRelease($this->keys) )->verify($zip, $sidecar)->version);
        self::assertStringNotContainsString($this->coreSecret, $output . file_get_contents($zip . '.sig.json'));
    }

    public function test_the_sign_script_refuses_a_key_that_is_not_the_compiled_one_of_its_id(): void
    {
        $zip = $this->archive(json_encode(self::manifest(), JSON_THROW_ON_ERROR));
        file_put_contents($this->dir . '/key.secret', $this->coreSecret);

        [$code, $output] = $this->sign($zip, 'core-2026-11', $this->dir . '/key.secret');

        self::assertSame(1, $code);
        self::assertStringContainsString('does not match', $output);
        self::assertFileDoesNotExist($zip . '.sig.json');
    }

    /** @return array{int, string} */
    private function sign(string $zip, string $keyId, string $keyFile): array
    {
        $env = ['FLUTE_RELEASE_KEY_ID' => $keyId, 'FLUTE_RELEASE_SIGNING_KEY_FILE' => $keyFile] + getenv();
        $script = dirname(__DIR__, 4) . '/scripts/release/sign.php';
        $process = proc_open([PHP_BINARY, $script, $zip], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), (string) $output];
    }

    /** @param array<string, mixed> $sidecar */
    private function assertRefused(string $reason, string $zip, array $sidecar): void
    {
        try {
            ( new SignedRelease($this->keys) )->verify($zip, $sidecar);
            self::fail('expected a refusal: ' . $reason);
        } catch (ReleaseVerificationException $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    private function archive(?string $manifest): string
    {
        $path = $this->dir . '/release-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('app/Core/App.php', '<?php');
        if ($manifest !== null) {
            $zip->addFromString(ReleaseManifest::FILE, $manifest);
        }
        $zip->close();

        return $path;
    }

    /** @return array<string, mixed> */
    private function sidecar(
        string $zip,
        ?string $secret = null,
        string $keyId = 'core-test',
        string $slug = ReleaseSignature::CORE_SLUG,
        ?string $manifestSha = null,
    ): array {
        $sha = (string) hash_file('sha256', $zip);
        $size = (int) filesize($zip);
        $manifestSha ??= ReleaseManifest::fromArray(self::manifest())->sha256();

        return [
            'format' => 2,
            'slug' => $slug,
            'version' => '2.0.1',
            'channel' => 'stable',
            'sha256' => $sha,
            'size' => $size,
            'manifest_sha256' => $manifestSha,
            'signing_key_id' => $keyId,
            'signature' => ReleaseSignature::sign(
                ReleaseSignature::canonical($slug, '2.0.1', 'stable', $sha, $size, $manifestSha),
                $secret ?? $this->coreSecret,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function manifest(): array
    {
        return [
            'format' => 1,
            'version' => '2.0.1',
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'php' => '>=8.2',
            'extensions' => [],
            'owned' => ['dirs' => ['app/Core'], 'trees' => [], 'files' => [], 'data' => [], 'seed_if_absent' => []],
            'files' => ['app/Core/App.php' => hash('sha256', '<?php')],
            'migrations' => [],
        ];
    }
}
