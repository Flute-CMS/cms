<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use DateTimeInterface;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Storage\S3StorageDisk;
use Flute\Tests\Support\FluteTestCase;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Psr\Log\AbstractLogger;
use RuntimeException;

final class S3StorageDiskTest extends FluteTestCase
{
    private const CONFIG = [
        'key' => 'AKIATESTKEY',
        'secret' => 'super-secret-value',
        'bucket' => 'site',
        'endpoint' => 'http://127.0.0.1:9000',
    ];

    public function test_url_uses_the_configured_cdn(): void
    {
        $disk = new S3StorageDisk(self::CONFIG + ['url' => 'https://cdn.test/']);

        self::assertSame('https://cdn.test/assets/uploads/a.webp', $disk->url('/assets/uploads/a.webp'));
        self::assertSame('https://cdn.test/backups/m.json', ( new S3StorageDisk([
            'root' => 'backups',
            'url' => 'https://cdn.test/',
        ] + self::CONFIG) )->url('m.json'));
    }

    public function test_url_without_a_cdn_is_path_style_on_the_endpoint(): void
    {
        $config = ['use_path_style_endpoint' => true] + self::CONFIG;

        self::assertSame('http://127.0.0.1:9000/site/a.webp', ( new S3StorageDisk($config) )->url('a.webp'));
        self::assertSame('http://127.0.0.1:9000/site/private/a.txt', ( new S3StorageDisk(['root' => 'private']
        + $config) )->url('a.txt'));
    }

    public function test_a_signed_link_is_short_lived_and_saves_under_the_given_name(): void
    {
        $disk = new S3StorageDisk(['use_path_style_endpoint' => true, 'root' => 'private_remote'] + self::CONFIG);
        $sign = new \ReflectionMethod($disk, 'filesystem');
        $fs = $sign->invoke($disk);

        $link = (string) $fs->temporaryUrl('demos/1/a.dem', new \DateTimeImmutable('+300 seconds'), [
            'get_object_options' => ['ResponseContentDisposition' => PrivateFiles::disposition('de_dust2 «финал».dem')],
        ]);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('http://127.0.0.1:9000/site/private_remote/demos/1/a.dem?', $link);
        self::assertSame('300', $query['X-Amz-Expires']);
        self::assertStringContainsString('AKIATESTKEY', (string) $query['X-Amz-Credential']);
        self::assertStringNotContainsString('super-secret-value', $link);
        self::assertSame(
            'attachment; filename="de_dust2 ______________.dem"; filename*=utf-8\'\'de_dust2%20%C2%AB%D1%84%D0%B8%D0%BD%D0%B0%D0%BB%C2%BB.dem',
            $query['response-content-disposition'],
        );
    }

    public function test_the_check_names_the_step_the_keys_may_not_do(): void
    {
        $denying = static fn(string $step): object => new class($step) {
            public bool $deleted = false;

            public function __construct(
                private readonly string $step,
            ) {
            }

            public function write(string $path, string $contents): void
            {
                $this->deny('write');
            }

            public function read(string $path): string
            {
                $this->deny('read');

                return 'flute';
            }

            public function delete(string $path): void
            {
                $this->deny('delete');
                $this->deleted = true;
            }

            private function deny(string $step): void
            {
                if ($step === $this->step) {
                    throw new class('denied') extends RuntimeException {
                        public function getAwsErrorCode(): string
                        {
                            return 'AccessDenied';
                        }
                    };
                }
            }
        };

        self::assertSame(
            'AccessDenied',
            ( new S3StorageDisk(self::CONFIG, filesystem: $denying('write')) )->check('p'),
        );
        $read = $denying('read');
        self::assertSame('ReadDenied', ( new S3StorageDisk(self::CONFIG, filesystem: $read) )->check('p'));
        self::assertTrue($read->deleted, 'the probe is removed even when it cannot be read');
        self::assertSame(
            'DeleteDenied',
            ( new S3StorageDisk(self::CONFIG, filesystem: $denying('delete')) )->check('p'),
        );
        self::assertNull(( new S3StorageDisk(self::CONFIG, filesystem: $denying('none')) )->check('p'));
    }

    public function test_the_disk_asks_for_the_name_only_when_given_one(): void
    {
        $fs = new class {
            /** @var list<array<string, mixed>> */
            public array $asked = [];

            public function fileExists(string $path): bool
            {
                return true;
            }

            /** @param array<string, mixed> $config */
            public function temporaryUrl(string $path, DateTimeInterface $expires, array $config = []): string
            {
                $this->asked[] = $config;

                return 'signed:' . $path;
            }
        };
        $disk = new S3StorageDisk(self::CONFIG, filesystem: $fs);

        $disk->temporaryUrl('a.dem', 60);
        $disk->temporaryUrl('a.dem', 60, 'match.dem');

        self::assertSame([], $fs->asked[0]);
        self::assertSame(
            'attachment; filename=match.dem',
            $fs->asked[1]['get_object_options']['ResponseContentDisposition'],
        );
        self::assertSame('application/octet-stream', $fs->asked[1]['get_object_options']['ResponseContentType']);
    }

    public function test_operations_go_through_the_filesystem(): void
    {
        $fs = self::memory();
        $disk = new S3StorageDisk(self::CONFIG, filesystem: $fs);

        self::assertTrue($disk->put('a/one.txt', 'hello'));
        self::assertTrue($disk->exists('a/one.txt'));
        self::assertSame('hello', $disk->get('a/one.txt'));
        self::assertSame(5, $disk->size('a/one.txt'));
        self::assertSame('signed:a/one.txt', $disk->temporaryUrl('a/one.txt', 60));

        $source = fopen('php://memory', 'r+b');
        fwrite($source, 'streamed');
        rewind($source);
        self::assertTrue($disk->writeStream('a/two.txt', $source));
        $read = $disk->readStream('a/two.txt');
        self::assertIsResource($read);
        self::assertSame('streamed', stream_get_contents($read));

        self::assertNull($disk->get('missing.txt'));
        self::assertNull($disk->size('missing.txt'));
        self::assertNull($disk->readStream('missing.txt'));
        self::assertNull($disk->temporaryUrl('missing.txt', 60));

        self::assertTrue($disk->delete('a/one.txt'));
        self::assertFalse($disk->exists('a/one.txt'));
        self::assertFalse($disk->deleteDirectory('/'));
        self::assertTrue($disk->deleteDirectory('a'));
        self::assertSame([], $fs->files);
    }

    public function test_a_real_flysystem_round_trip_lists_and_removes_what_was_written(): void
    {
        $disk = new S3StorageDisk(self::CONFIG, filesystem: new Filesystem(new InMemoryFilesystemAdapter()));

        self::assertTrue($disk->put('backups/one.zip', 'abc'));
        self::assertTrue($disk->put('backups/nested/two.zip', 'x'));
        self::assertSame('abc', $disk->get('backups/one.zip'));
        self::assertSame(3, $disk->size('backups/one.zip'));
        self::assertGreaterThan(0, $disk->lastModified('backups/one.zip'));

        $files = $disk->files('/backups/');
        self::assertSame(
            [['name' => 'one.zip', 'size' => 3]],
            array_map(static fn(array $f): array => ['name' => $f['name'], 'size' => $f['size']], $files),
        );
        self::assertNull($disk->check('probe.txt'));
        self::assertFalse($disk->exists('probe.txt'));

        self::assertTrue($disk->deleteDirectory('backups'));
        self::assertFalse($disk->exists('backups/nested/two.zip'));
        self::assertNull($disk->get('backups/one.zip'));
    }

    public function test_a_failing_backend_returns_the_contract_value_and_logs_no_secret(): void
    {
        $logger = new class extends AbstractLogger {
            public string $log = '';

            public function log($level, $message, array $context = []): void
            {
                $this->log .= $message . json_encode($context);
            }
        };
        $failing = new class {
            public function __call(string $name, array $arguments): never
            {
                throw new RuntimeException('Signature for AKIATESTKEY with super-secret-value did not match');
            }
        };
        $disk = new S3StorageDisk(self::CONFIG, $logger, $failing);

        self::assertFalse($disk->put('a.txt', 'x'));
        self::assertNull($disk->get('a.txt'));
        self::assertFalse($disk->exists('a.txt'));
        self::assertFalse($disk->delete('a.txt'));
        self::assertNull($disk->temporaryUrl('a.txt', 60));
        self::assertStringContainsString('s3 put failed', $logger->log);
        self::assertStringNotContainsString('AKIATESTKEY', $logger->log);
        self::assertStringNotContainsString('super-secret-value', $logger->log);
    }

    private static function memory(): object
    {
        return new class {
            /** @var array<string, string> */
            public array $files = [];

            public function write(string $path, string $contents): void
            {
                $this->files[$path] = $contents;
            }

            /** @param resource $resource */
            public function writeStream(string $path, $resource): void
            {
                $this->files[$path] = (string) stream_get_contents($resource);
            }

            public function read(string $path): string
            {
                return $this->files[$path];
            }

            /** @return resource */
            public function readStream(string $path)
            {
                $stream = fopen('php://memory', 'r+b');
                fwrite($stream, $this->files[$path]);
                rewind($stream);

                return $stream;
            }

            public function fileExists(string $path): bool
            {
                return isset($this->files[$path]);
            }

            public function fileSize(string $path): int
            {
                return strlen($this->files[$path]);
            }

            public function delete(string $path): void
            {
                unset($this->files[$path]);
            }

            public function deleteDirectory(string $path): void
            {
                $prefix = rtrim($path, '/') . '/';
                $this->files = array_filter(
                    $this->files,
                    static fn(string $key): bool => !str_starts_with($key, $prefix),
                    ARRAY_FILTER_USE_KEY,
                );
            }

            public function temporaryUrl(string $path, DateTimeInterface $expires): string
            {
                return 'signed:' . $path;
            }
        };
    }
}
