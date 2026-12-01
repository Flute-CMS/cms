<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Storage\S3StorageDisk;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('requires-minio')]
final class S3StorageMinioTest extends TestCase
{
    private S3StorageDisk $disk;

    private string $root;

    protected function setUp(): void
    {
        $endpoint = (string) getenv('MINIO_TEST_ENDPOINT');
        $live = $endpoint !== '' && @file_get_contents($endpoint . '/minio/health/live') !== false;
        if (!$live) {
            self::markTestSkipped('No MinIO at MINIO_TEST_ENDPOINT.');
        }
        $this->root = 'test-' . bin2hex(random_bytes(4));
        $this->disk = new S3StorageDisk([
            'endpoint' => $endpoint,
            'bucket' => (string) ( getenv('MINIO_TEST_BUCKET') ?: 'flute-test' ),
            'key' => (string) getenv('MINIO_TEST_KEY'),
            'secret' => (string) getenv('MINIO_TEST_SECRET'),
            'use_path_style_endpoint' => true,
            'root' => $this->root,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->disk)) {
            $this->disk->deleteDirectory('d');
        }
    }

    public function test_every_operation_of_the_contract_against_a_real_bucket(): void
    {
        self::assertNull($this->disk->check('d/probe.txt'));

        self::assertTrue($this->disk->put('d/a.txt', 'hello'));
        self::assertTrue($this->disk->exists('d/a.txt'));
        self::assertSame('hello', $this->disk->get('d/a.txt'));
        self::assertSame(5, $this->disk->size('d/a.txt'));
        self::assertGreaterThan(0, $this->disk->lastModified('d/a.txt'));
        self::assertSame(['a.txt'], array_column($this->disk->files('d'), 'name'));
        self::assertNull($this->disk->get('d/missing.txt'));
        self::assertNull($this->disk->temporaryUrl('d/missing.txt', 60));

        self::assertTrue($this->disk->delete('d/a.txt'));
        self::assertFalse($this->disk->exists('d/a.txt'));
    }

    public function test_a_large_file_goes_up_and_down_as_a_stream(): void
    {
        $source = tmpfile();
        $chunk = random_bytes(1_048_576);
        for ($i = 0; $i < 24; $i++) {
            fwrite($source, $chunk);
        }
        rewind($source);
        $sha = hash_file('sha256', stream_get_meta_data($source)['uri']);
        $before = memory_get_usage();

        self::assertTrue($this->disk->writeStream('d/big.dem', $source));
        self::assertLessThan(16 * 1_048_576, memory_get_peak_usage() - $before, 'a 24 MB file is not held in memory');
        self::assertSame(24 * 1_048_576, $this->disk->size('d/big.dem'));

        $read = $this->disk->readStream('d/big.dem');
        self::assertIsResource($read);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $read);
        self::assertSame($sha, hash_final($hash));
    }

    public function test_a_signed_link_downloads_under_the_given_name_and_dies(): void
    {
        $this->disk->put('d/m.dem', 'demo');
        $link = (string) $this->disk->temporaryUrl('d/m.dem', 2, 'de_mirage 2026.dem');

        $headers = get_headers($link, true);
        self::assertIsArray($headers);
        self::assertStringContainsString(' 200 ', (string) $headers[0]);
        self::assertSame('application/octet-stream', $headers['Content-Type']);
        self::assertSame('attachment; filename="de_mirage 2026.dem"', $headers['Content-Disposition']);
        self::assertSame('demo', file_get_contents($link));

        sleep(3);
        self::assertStringContainsString(' 403 ', (string) ( get_headers($link)[0] ?? '' ));
    }

    public function test_removing_a_folder_removes_everything_under_it(): void
    {
        $this->disk->put('d/x/1.txt', '1');
        $this->disk->put('d/x/y/2.txt', '2');

        self::assertTrue($this->disk->deleteDirectory('d/x'));
        self::assertFalse($this->disk->exists('d/x/1.txt'));
        self::assertFalse($this->disk->exists('d/x/y/2.txt'));
    }
}
