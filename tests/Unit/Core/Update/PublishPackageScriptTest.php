<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\Update\Package\CanonicalJson;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class PublishPackageScriptTest extends FluteTestCase
{
    private const TOKEN = 'tok_never_printed_123';

    private string $dir;

    private PackageManifest $manifest;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-publish-package-' . bin2hex(random_bytes(6));
        $this->manifest = PackageManifest::fromArray([
            'format' => 1,
            'type' => 'module',
            'slug' => 'example',
            'key' => 'Example',
            'version' => '3.0.0',
            'channel' => 'stable',
            'requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => new \stdClass()],
            'files' => ['module.json' => hash('sha256', '{}')],
            'migrations' => [],
        ]);
        $files = new Filesystem();
        $files->dumpFile($this->dir . '/example-3.0.0.manifest.json', $this->manifest->canonicalJson());
        $files->dumpFile($this->dir . '/token', self::TOKEN . "\n");
        $files->dumpFile($this->dir . '/changes.md', "- first\n");
        $this->zip($this->manifest->canonicalJson());
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->dir);
    }

    public function test_dry_run_prints_the_draft_without_signature_or_token(): void
    {
        [$code, $output] = $this->publish('--changelog=' . $this->dir . '/changes.md', '--dry-run');

        self::assertSame(0, $code, $output);
        self::assertStringNotContainsString(self::TOKEN, $output);
        $lines = array_values(array_filter(explode("\n", $output)));
        $requests = array_map(static fn(string $line): array => json_decode(
            $line,
            true,
            64,
            JSON_THROW_ON_ERROR,
        ), $lines);

        self::assertSame('POST', $requests[0]['method']);
        self::assertStringEndsWith('/internal/release/upload-url', $requests[0]['url']);
        self::assertSame(['slug', 'version', 'channel', 'size', 'sha256'], array_keys($requests[0]['body']));
        self::assertSame('PUT', $requests[1]['method']);

        $draft = $requests[2]['body'];
        self::assertStringEndsWith('/internal/release', $requests[2]['url']);
        self::assertSame($this->manifest->sha256(), $draft['manifest_sha256']);
        self::assertSame(hash_file('sha256', $this->dir . '/example-3.0.0.zip'), $draft['sha256']);
        self::assertSame(filesize($this->dir . '/example-3.0.0.zip'), $draft['size']);
        self::assertSame('example', $draft['slug']);
        self::assertSame("- first\n", $draft['changelog_md']);
        self::assertSame(
            $this->manifest->canonicalJson(),
            CanonicalJson::encode(json_decode($lines[2], false, 64, JSON_THROW_ON_ERROR)->body->manifest),
        );
        self::assertArrayNotHasKey('signature', $draft);
        self::assertArrayNotHasKey('signing_key_id', $draft);
        self::assertArrayNotHasKey('token', $draft);
    }

    public function test_the_author_flag_sends_the_package_to_the_author_routes(): void
    {
        [$code, $output] = $this->publish('--author', '--dry-run');

        self::assertSame(0, $code, $output);
        $urls = array_column(array_map(static fn(string $line): array => json_decode(
            $line,
            true,
            64,
            JSON_THROW_ON_ERROR,
        ), array_values(array_filter(explode("\n", $output)))), 'url');

        self::assertStringEndsWith('/v2/author/release/upload-url', $urls[0]);
        self::assertStringEndsWith('/v2/author/release', $urls[2]);
        self::assertStringNotContainsString('/internal/', $output);
    }

    public function test_a_manifest_that_is_not_the_one_in_the_archive_is_refused(): void
    {
        $this->zip(str_replace('"3.0.0"', '"3.0.1"', $this->manifest->canonicalJson()));

        [$code, $output] = $this->publish('--dry-run');

        self::assertSame(1, $code);
        self::assertStringContainsString('flute-release.json', $output);
    }

    public function test_remote_files_are_uploaded_before_the_draft_and_must_lie_beside_the_archive(): void
    {
        $sha = hash('sha256', 'video');
        $this->zip(
            $this->manifest->canonicalJson(),
            (string) json_encode([
                'slug' => 'example',
                'version' => '3.0.0',
                'files' => ['Resources/assets/intro/a.mp4' => ['sha256' => $sha, 'size' => 5]],
            ]),
        );

        [$code, $output] = $this->publish('--dry-run');

        self::assertSame(1, $code);
        self::assertStringContainsString('example-3.0.0.remote/' . $sha, $output);

        ( new Filesystem() )->dumpFile($this->dir . '/example-3.0.0.remote/' . $sha, 'video');
        [$code, $output] = $this->publish('--dry-run');

        self::assertSame(0, $code, $output);
        $first = json_decode(strtok($output, "\n"), true, 64, JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/internal/release/file-upload-url', $first['url']);
        self::assertSame(['slug' => 'example', 'version' => '3.0.0', 'sha256' => $sha, 'size' => 5], $first['body']);
    }

    /** @return array{int, string} */
    private function publish(string ...$options): array
    {
        $command = [
            PHP_BINARY,
            self::projectPath('scripts/release/publish-package.php'),
            $this->dir . '/example-3.0.0.zip',
            $this->dir . '/example-3.0.0.manifest.json',
            '--api=https://platform.invalid/api',
            '--token-file=' . $this->dir . '/token',
            ...array_values($options),
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), (string) $output];
    }

    private function zip(string $manifestJson, ?string $remoteList = null): void
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->dir . '/example-3.0.0.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString(ReleaseManifest::FILE, $manifestJson);
        $zip->addFromString('Example/module.json', '{}');
        if ($remoteList !== null) {
            $zip->addFromString('Example/' . ModuleRemoteFiles::LIST, $remoteList);
        }
        $zip->close();
    }
}
