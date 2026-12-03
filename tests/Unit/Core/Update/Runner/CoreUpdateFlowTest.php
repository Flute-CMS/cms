<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Runner\FeedRelease;
use Flute\Core\Update\Runner\UpdateStarter;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

final class CoreUpdateFlowTest extends FluteTestCase
{
    private const OLD = '2.0.0';

    private const NEW = '2.0.1';

    private const MARKERS = [
        'app/Core/VERSION',
        'bootstrap/VERSION',
        'vendor/VERSION',
        'index.php',
        'public/assets/app.css',
        'storage/app/icons/sprites/VERSION',
    ];

    private string $base;

    private string $public;

    private string $secret;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is not available.');
        }

        $this->base = sys_get_temp_dir() . '/flute-flow-' . bin2hex(random_bytes(6)) . '/';
        $pair = sodium_crypto_sign_keypair();
        $this->public = base64_encode(sodium_crypto_sign_publickey($pair));
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($pair));

        foreach (self::MARKERS as $path) {
            $this->put($path, self::OLD);
        }
        $this->put('public/assets/old.css', 'old');
        $installed = (string) json_encode($this->manifest(self::OLD, [
            ...array_fill_keys(self::MARKERS, self::OLD),
            'public/assets/old.css' => 'old',
        ]));
        $this->put('storage/app/update/installed-release.json', $installed);
        $this->put('storage/app/update/releases/' . self::OLD . '.json', $installed);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_full_update_and_restore(): void
    {
        ( new UpdateStarter($this->base, self::OLD) )->start($this->release(), fromCli: true, skipDump: true);

        self::assertSame('done', $this->drive());
        self::assertSame([self::NEW], $this->versions());
        self::assertFileDoesNotExist($this->base . 'public/assets/old.css');
        self::assertFileExists($this->base . 'public/favicon.ico');
        self::assertFileExists(
            $this->base . 'storage/app/update/runner-' . $this->journal()['id'] . '/update-runner.php',
        );

        $starter = new UpdateStarter($this->base, self::NEW);
        self::assertSame([self::OLD], $starter->available());
        $starter->restore(self::OLD, fromCli: true);

        self::assertSame('done', $this->drive());
        self::assertSame([self::OLD], $this->versions());
        self::assertSame('old', file_get_contents($this->base . 'public/assets/old.css'));
        self::assertSame([self::NEW], ( new UpdateStarter($this->base, self::OLD) )->available());
    }

    #[DataProvider('steps')]
    public function test_fault_at_each_step_recovers(string $at): void
    {
        ( new UpdateStarter($this->base, self::OLD) )->start($this->release(), fromCli: true, skipDump: true);

        $this->drive($at);
        self::assertNotContains($this->journal()['phase'], ['done', 'failed'], 'the fault ended the process at ' . $at);
        self::assertSame('The process ended in the step.', $this->journal()['error']['message'] ?? null);
        $phase = $this->drive();

        self::assertSame('done', $phase, (string) json_encode($this->journal()['log'] ?? []));
        self::assertSame([self::NEW], $this->versions());
    }

    /** @return iterable<string, array{string}> */
    public static function steps(): iterable
    {
        foreach ([
            'prepare' => ['check', 'fetch', 'verify', 'extract', 'hashes', 'modified', 'runner'],
            'switch' => ['drain', 'dirs', 'files', 'trees', 'data', 'seed', 'opcache'],
            'migrate' => ['config', 'site_copies', 'migrations'],
            'verify' => ['smoke'],
            'finish' => ['finish'],
        ] as $phase => $names) {
            foreach ($names as $name) {
                yield $phase . ':' . $name => [$phase . ':' . $name];
            }
        }
    }

    public function test_a_failing_verify_rolls_every_marker_back(): void
    {
        ( new UpdateStarter($this->base, self::OLD) )->start(
            $this->release(['app/Core/VERSION' => 'not ' . self::NEW]),
            fromCli: true,
            skipDump: true,
        );

        self::assertSame('failed', $this->drive());
        self::assertSame('stale_code', $this->journal()['error']['code']);
        self::assertSame([self::OLD], $this->versions());
        self::assertSame('old', file_get_contents($this->base . 'public/assets/old.css'));
        self::assertFileDoesNotExist($this->base . 'public/favicon.ico');
        $id = $this->journal()['id'];
        foreach (['stage/' . $id, $id, 'runner-' . $id] as $left) {
            self::assertDirectoryDoesNotExist($this->base . 'storage/app/update/' . $left);
        }
    }

    private function drive(string $fault = ''): string
    {
        $env = [
            ...getenv(),
            'SITE_BASE' => $this->base,
            'FLOW_PUBLIC_KEY' => $this->public,
            'FLUTE_UPDATE_LAB' => '1',
            'FLUTE_UPDATE_FAULT' => $fault,
        ];
        $process = proc_open(
            [\PHP_BINARY, __DIR__ . '/Fixtures/flow-tick.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);

        self::assertSame($fault === '' ? 0 : 70, $code, $out . $err);

        return $out;
    }

    /** @return list<string> */
    private function versions(): array
    {
        return array_values(array_unique(array_map(
            fn(string $path): string => (string) @file_get_contents($this->base . $path),
            self::MARKERS,
        )));
    }

    /** @return array<string, mixed> */
    private function journal(): array
    {
        return (array) json_decode((string) file_get_contents($this->base . 'storage/app/update/journal.json'), true);
    }

    private function put(string $path, string $body): void
    {
        if (!is_dir(dirname($this->base . $path))) {
            mkdir(dirname($this->base . $path), 0o775, true);
        }
        file_put_contents($this->base . $path, $body);
    }

    /**
     * @param array<string, string> $files path => body
     * @return array<string, mixed>
     */
    private function manifest(string $version, array $files): array
    {
        return [
            'format' => 1,
            'version' => $version,
            'channel' => 'stable',
            'min_from' => self::OLD,
            'php' => '>=8.2',
            'extensions' => [],
            'owned' => [
                'dirs' => ['app/Core', 'bootstrap', 'vendor'],
                'trees' => ['public/assets'],
                'files' => ['index.php'],
                'data' => ['storage/app/icons/sprites'],
                'seed_if_absent' => ['public/favicon.ico'],
            ],
            'files' => array_map(static fn(string $body): string => hash('sha256', $body), $files),
            'migrations' => [],
        ];
    }

    /** @param array<string, string> $override bodies that differ from the version marker */
    private function release(array $override = []): FeedRelease
    {
        $root = dirname(__DIR__, 5);
        $files = [
            ...array_fill_keys(self::MARKERS, self::NEW),
            'public/favicon.ico' => 'icon',
            'bootstrap/update-runner.php' => (string) file_get_contents($root . '/bootstrap/update-runner.php'),
            'bootstrap/update-switch.php' => (string) file_get_contents($root . '/bootstrap/update-switch.php'),
            ...$override,
        ];
        $manifest = $this->manifest(self::NEW, $files);

        $path = $this->base . 'feed/flute-core-' . self::NEW . '.zip';
        mkdir(dirname($path), 0o775, true);
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString(ReleaseManifest::FILE, (string) json_encode($manifest));
        foreach ($files as $name => $body) {
            $zip->addFromString($name, $body);
        }
        $zip->close();

        $sha = (string) hash_file('sha256', $path);
        $size = (int) filesize($path);
        $manifestSha = ReleaseManifest::fromArray($manifest)->sha256();

        return new FeedRelease(self::NEW, 'stable', $path, [
            'format' => 2,
            'slug' => ReleaseSignature::CORE_SLUG,
            'version' => self::NEW,
            'channel' => 'stable',
            'sha256' => $sha,
            'size' => $size,
            'manifest_sha256' => $manifestSha,
            'signing_key_id' => 'core-test',
            'signature' => ReleaseSignature::sign(
                ReleaseSignature::canonical(
                    ReleaseSignature::CORE_SLUG,
                    self::NEW,
                    'stable',
                    $sha,
                    $size,
                    $manifestSha,
                ),
                $this->secret,
            ),
        ]);
    }
}
