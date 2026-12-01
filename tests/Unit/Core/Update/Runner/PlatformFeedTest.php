<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\LocalFeed;
use Flute\Core\Update\Runner\PlatformFeed;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use ZipArchive;

final class PlatformFeedTest extends FluteTestCase
{
    private const PART = 2 * 1024 * 1024;

    private string $dir;

    private string $secret;

    private string $archive;

    private MockHandler $http;

    private PlatformFeed $feed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-pf-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $pair = sodium_crypto_sign_keypair();
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $this->archive = $this->pack();
        $this->http = new MockHandler();
        $this->feed = new PlatformFeed(
            $this->dir,
            new PlatformClient(
                new Client(['handler' => HandlerStack::create($this->http), 'http_errors' => false]),
                static fn() => null,
                'https://example.test',
            ),
            new SignedRelease(new ReleaseKeys([
                'core-test' => ['key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'scope' => 'core'],
            ])),
            static fn(): ?string => null,
            new NullLogger(),
            installed: '2.0.0',
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function test_a_dropped_download_goes_on_from_where_it_stopped(): void
    {
        $row = $this->offer();
        $this->http->append($this->part(...), new Response(503));

        try {
            $this->feed->advance($row, 60);
            self::fail('a broken CDN is an error');
        } catch (RuntimeException) {
            self::assertSame(self::PART, $this->feed->received($row));
        }

        $offsets = [];
        $this->http->append(...array_fill(0, 2, function (RequestInterface $r) use (&$offsets): ResponseInterface {
            $offsets[] = $r->getHeaderLine('Range');

            return $this->part($r);
        }));
        self::assertTrue($this->feed->advance($row, 60));
        self::assertStringStartsWith('bytes=' . self::PART . '-', $offsets[0]);

        $local = ( new LocalFeed($this->dir . '/' . LocalFeed::FILE) )->latest('stable', '2.0.0');
        self::assertSame('2.0.1', $local?->version);
        self::assertSame($this->archive, file_get_contents($local->archivePath));
    }

    public function test_the_time_budget_ends_a_step_between_parts(): void
    {
        $row = $this->offer();
        $this->http->append($this->part(...));

        self::assertFalse($this->feed->advance($row, 0.0));
        self::assertSame(self::PART, $this->feed->received($row));
    }

    public function test_an_answer_of_another_range_is_refused(): void
    {
        $row = $this->offer();
        $this->http->append($this->part(...), new Response(200, [], $this->archive));
        self::assertFalse($this->feed->advance($row, 0.0));

        $this->expectException(RuntimeException::class);
        $this->feed->advance($row, 60);
    }

    public function test_a_package_signed_by_another_key_is_thrown_away(): void
    {
        $row = $this->offer(base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
        $this->http->append($this->part(...), $this->part(...), $this->part(...));

        try {
            $this->feed->advance($row, 60);
            self::fail('the signature is not ours');
        } catch (RuntimeException) {
            self::assertFalse($this->feed->started($row));
            self::assertFileDoesNotExist($this->dir . '/' . LocalFeed::FILE);
        }
    }

    public function test_a_withdrawn_or_too_far_release_is_not_offered(): void
    {
        $row = $this->row();
        $this->answer([
            ['version' => '3.0.0', 'min_from' => '2.5.0'] + $row,
            ['version' => '2.0.2', 'yanked' => true] + $row,
            $row,
        ]);

        self::assertSame('2.0.1', $this->feed->refresh('stable')['version'] ?? null);
    }

    public function test_an_unreachable_platform_keeps_the_known_release_and_is_asked_again_later(): void
    {
        $this->offer();
        $this->http->append(new Response(400));

        self::assertSame('2.0.1', $this->feed->refresh('stable', maxAge: 0)['version'] ?? null);
        self::assertSame('2.0.1', $this->feed->refresh('stable')['version'] ?? null, 'nothing is asked again');
    }

    public function test_a_release_taken_back_leaves_the_local_feed_with_its_archive(): void
    {
        $row = $this->offer();
        $this->http->append($this->part(...), $this->part(...), $this->part(...));
        self::assertTrue($this->feed->advance($row, 60));

        $this->answer([['yanked' => true] + $row]);
        self::assertNull($this->feed->refresh('stable', maxAge: 0));
        self::assertSame([], glob($this->dir . '/storage/app/update/download/*'));
        self::assertNull(( new LocalFeed($this->dir . '/' . LocalFeed::FILE) )->latest('stable', '2.0.0'));
    }

    /** @return array<string, mixed> */
    private function offer(?string $secret = null): array
    {
        $this->answer([$this->row($secret)]);
        $row = $this->feed->refresh('stable');
        self::assertNotNull($row);

        return $row;
    }

    /** @param list<array<string, mixed>> $releases */
    private function answer(array $releases): void
    {
        $this->http->append(new Response(200, [], json_encode(['releases' => $releases], JSON_THROW_ON_ERROR)));
    }

    private function part(RequestInterface $request): ResponseInterface
    {
        self::assertSame(1, preg_match('/^bytes=(\d+)-(\d+)$/', $request->getHeaderLine('Range'), $m));

        return new Response(
            206,
            ['Content-Range' => "bytes {$m[1]}-{$m[2]}/" . strlen($this->archive)],
            substr($this->archive, (int) $m[1], (int) $m[2] - (int) $m[1] + 1),
        );
    }

    /** @return array<string, mixed> */
    private function row(?string $secret = null): array
    {
        $sha = hash('sha256', $this->archive);
        $size = strlen($this->archive);
        $manifest = ReleaseManifest::fromArray(self::manifest())->sha256();

        return [
            'version' => '2.0.1',
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'download_url' => 'https://cdn.example.test/flute.zip',
            'yanked' => false,
            'sidecar' => [
                'format' => 2,
                'slug' => ReleaseSignature::CORE_SLUG,
                'version' => '2.0.1',
                'channel' => 'stable',
                'sha256' => $sha,
                'size' => $size,
                'manifest_sha256' => $manifest,
                'signing_key_id' => 'core-test',
                'signature' => ReleaseSignature::sign(
                    ReleaseSignature::canonical(ReleaseSignature::CORE_SLUG, '2.0.1', 'stable', $sha, $size, $manifest),
                    $secret ?? $this->secret,
                ),
            ],
        ];
    }

    private function pack(): string
    {
        $path = $this->dir . '/made.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('app/Core/App.php', '<?php');
        $zip->addFromString('noise', random_bytes(5 * 1024 * 1024));
        $zip->addFromString(ReleaseManifest::FILE, json_encode(self::manifest(), JSON_THROW_ON_ERROR));
        $zip->close();

        return (string) file_get_contents($path);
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
