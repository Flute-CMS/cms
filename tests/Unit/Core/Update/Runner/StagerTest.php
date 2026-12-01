<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\Stager;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;
use ZipArchive;

final class StagerTest extends FluteTestCase
{
    private const ID = 'a1b2c3d4-0000-4000-8000-000000000001';

    private string $base;

    private string $secret;

    private Stager $stager;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-stager-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'bootstrap', 0o775, true);
        file_put_contents($this->base . 'bootstrap/update-runner.php', 'runner live');

        $pair = sodium_crypto_sign_keypair();
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $keys = new ReleaseKeys([
            'core-test' => ['key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'scope' => 'core'],
        ]);
        $this->stager = new Stager($this->base, new SignedRelease($keys));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_extracted_files_get_extraction_mtime(): void
    {
        $started = time();

        $j = $this->through('extract', $this->journal($this->release()));

        $file = $this->base . $j['paths']['stage'] . '/app/Core/App.php';
        self::assertSame('<?php // 2.0.1', file_get_contents($file));
        self::assertGreaterThanOrEqual($started, filemtime($file), 'the archive says 1 700 000 000');
    }

    public function test_tampered_byte_fails_verify(): void
    {
        $j = $this->stager->fetch($this->journal($this->release()), microtime(true) + 5);
        $archive = $this->base . $j['paths']['archive'];
        $bytes = (string) file_get_contents($archive);
        $bytes[20] = $bytes[20] === 'x' ? 'y' : 'x';
        file_put_contents($archive, $bytes);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^verify_sha256: /');

        $this->stager->verify($j);
    }

    public function test_fetch_resumes_from_the_offset_after_a_kill(): void
    {
        $j = $this->journal($this->release(['vendor/big.bin' => random_bytes(3 << 20)]));

        $calls = 0;
        do {
            unset($j['next']);
            $j = $this->stager->fetch($j, microtime(true));
            if (( $j['next'] ?? null ) === 'more') {
                file_put_contents($this->base . $j['paths']['archive'], 'torn write', FILE_APPEND);
            }
            $calls++;
        } while (( $j['next'] ?? null ) === 'more');

        self::assertGreaterThan(2, $calls);
        $this->stager->verify($j);
    }

    public function test_resume_extract_after_kill(): void
    {
        $j = $this->through('verify', $this->journal($this->release()));

        $first = $this->stager->extract($j, microtime(true));
        self::assertSame(['more', 1], [$first['next'], $first['extract_index']]);
        unset($first['next']);
        $this->stager->extract($first, microtime(true));

        $j = $this->stager->extract($first, microtime(true) + 5);
        self::assertArrayNotHasKey('next', $j);
        $j = $this->stager->hashes($j, microtime(true) + 5);
        self::assertArrayNotHasKey('next', $j);
        $stage = $this->base . $j['paths']['stage'];
        self::assertSame('runner 2.0.1', file_get_contents($stage . '/bootstrap/update-runner.php'));
    }

    public function test_changed_stage_file_fails_hashes(): void
    {
        $j = $this->through('extract', $this->journal($this->release()));
        file_put_contents($this->base . $j['paths']['stage'] . '/app/Core/App.php', '<?php // changed');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hash_mismatch: app/Core/App.php');

        $this->stager->hashes($j, microtime(true) + 5);
    }

    public function test_zip_slip_entry_rejected(): void
    {
        $j = $this->through('verify', $this->journal($this->release(['../escaped.php' => '<?php'])));

        try {
            $this->stager->extract($j, microtime(true) + 5);
            self::fail('an entry outside the stage was extracted');
        } catch (RuntimeException $e) {
            self::assertStringStartsWith('unsafe_entry:', $e->getMessage());
        }

        self::assertFileDoesNotExist($this->base . 'storage/app/update/stage/escaped.php');
    }

    public function test_modified_lists_owned_files_changed_on_the_site(): void
    {
        mkdir($this->base . 'app/Core', 0o775, true);
        file_put_contents($this->base . 'app/Core/App.php', '<?php // patched by the owner');
        file_put_contents($this->base . 'bootstrap/app.php', '<?php // 2.0.0');
        mkdir($this->base . 'storage/app/update', 0o775, true);
        file_put_contents($this->base . 'storage/app/update/installed-release.json', json_encode([
            'files' => [
                'app/Core/App.php' => hash('sha256', '<?php // 2.0.0'),
                'bootstrap/app.php' => hash('sha256', '<?php // 2.0.0'),
                'bootstrap/gone.php' => hash('sha256', 'gone'),
            ],
        ]));

        $j = $this->stager->modified($this->journal($this->release()), microtime(true) + 5);

        self::assertSame(['app/Core/App.php'], $j['local_changes']);
    }

    public function test_runner_copied_from_stage_not_live(): void
    {
        $j = $this->through('hashes', $this->journal($this->release()));

        $j = $this->stager->runner($j);

        self::assertSame('storage/app/update/runner-' . self::ID, $j['paths']['runner']);
        self::assertSame('runner 2.0.1', file_get_contents($this->base . $j['paths']['runner'] . '/update-runner.php'));
        self::assertSame('switch 2.0.1', file_get_contents($this->base . $j['paths']['runner'] . '/update-switch.php'));
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function through(string $last, array $j): array
    {
        foreach (['fetch', 'verify', 'extract', 'hashes'] as $step) {
            do {
                unset($j['next']);
                $j = $step === 'verify' ? $this->stager->verify($j) : $this->stager->{$step}($j, microtime(true) + 5);
            } while (( $j['next'] ?? null ) === 'more');
            if ($step === $last) {
                break;
            }
        }

        return $j;
    }

    /**
     * @param array{string, array<string, mixed>} $release
     * @return array<string, mixed>
     */
    private function journal(array $release): array
    {
        return [
            'format' => 1,
            'id' => self::ID,
            'from' => '2.0.0',
            'to' => '2.0.1',
            'mode' => 'update',
            'source' => ['archive' => $release[0], 'sidecar' => $release[1]],
            'paths' => [],
        ];
    }

    /**
     * @param array<string, string> $extra entries outside the manifest's files
     * @return array{string, array<string, mixed>} archive path and its sidecar
     */
    private function release(array $extra = []): array
    {
        $files = [
            'app/Core/App.php' => '<?php // 2.0.1',
            'bootstrap/update-runner.php' => 'runner 2.0.1',
            'bootstrap/update-switch.php' => 'switch 2.0.1',
        ];
        $manifest = [
            'format' => 1,
            'version' => '2.0.1',
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'php' => '>=8.2',
            'extensions' => [],
            'owned' => [
                'dirs' => ['app/Core', 'bootstrap', 'vendor'],
                'trees' => [],
                'files' => [],
                'data' => [],
                'seed_if_absent' => [],
            ],
            'files' => array_map(static fn(string $body): string => hash('sha256', $body), $files),
            'migrations' => [],
        ];

        $path = $this->base . 'feed/flute-core-2.0.1.zip';
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString(ReleaseManifest::FILE, (string) json_encode($manifest));
        $zip->addEmptyDir('app/Core');
        foreach ([...$files, ...$extra] as $name => $body) {
            $zip->addFromString($name, $body);
            $zip->setMtimeName($name, 1_700_000_000);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        $zip->close();

        $sha = (string) hash_file('sha256', $path);
        $size = (int) filesize($path);
        $manifestSha = ReleaseManifest::fromArray($manifest)->sha256();

        return [
            $path,
            [
                'format' => 2,
                'slug' => ReleaseSignature::CORE_SLUG,
                'version' => '2.0.1',
                'channel' => 'stable',
                'sha256' => $sha,
                'size' => $size,
                'manifest_sha256' => $manifestSha,
                'signing_key_id' => 'core-test',
                'signature' => ReleaseSignature::sign(
                    ReleaseSignature::canonical(
                        ReleaseSignature::CORE_SLUG,
                        '2.0.1',
                        'stable',
                        $sha,
                        $size,
                        $manifestSha,
                    ),
                    $this->secret,
                ),
            ],
        ];
    }
}
