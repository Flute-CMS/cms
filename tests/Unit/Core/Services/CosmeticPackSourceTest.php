<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Services\CosmeticPackSource;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;
    use RuntimeException;
    use ZipArchive;

    final class CosmeticPackSourceTest extends TestCase
    {
        private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\0\0\x01\x01\0\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

        private string $dir;

        protected function setUp(): void
        {
            $this->dir = sys_get_temp_dir() . '/flute-pack-test-' . bin2hex(random_bytes(4));
            mkdir($this->dir);
        }

        protected function tearDown(): void
        {
            foreach (glob($this->dir . '/{,out/,out/sub/}*', GLOB_BRACE) ?: [] as $f) {
                is_file($f) && unlink($f);
            }
            @rmdir($this->dir . '/out/sub');
            @rmdir($this->dir . '/out');
            @rmdir($this->dir);
        }

        public function test_archive_url_per_host(): void
        {
            self::assertSame('https://codeload.github.com/Flute-CMS/cosmetics/zip/refs/heads/main', CosmeticPackSource::archiveUrl([
                'repo' => 'https://github.com/Flute-CMS/cosmetics.git/',
            ]));
            self::assertSame('https://gitlab.com/a/b/-/archive/dev/b.zip', CosmeticPackSource::archiveUrl([
                'repo' => 'https://gitlab.com/a/b',
                'branch' => 'dev',
            ]));
            self::assertSame('https://codeberg.org/a/b/archive/main.zip', CosmeticPackSource::archiveUrl([
                'repo' => 'https://codeberg.org/a/b',
            ]));
        }

        public function test_token_selects_api_endpoint_with_header_and_never_url(): void
        {
            $gh = CosmeticPackSource::archiveRequest([
                'repo' => 'https://github.com/Flute-CMS/cosmetics',
            ], 'ghp_SECRET');
            self::assertSame('https://api.github.com/repos/Flute-CMS/cosmetics/zipball/main', $gh['url']);
            self::assertSame('Bearer ghp_SECRET', $gh['headers']['Authorization']);

            $gl = CosmeticPackSource::archiveRequest([
                'repo' => 'https://gitlab.com/a/b',
                'branch' => 'dev',
            ], 'glpat-SECRET');
            self::assertSame('https://gitlab.com/api/v4/projects/a%2Fb/repository/archive.zip?sha=dev', $gl['url']);
            self::assertSame('glpat-SECRET', $gl['headers']['PRIVATE-TOKEN']);

            $gt = CosmeticPackSource::archiveRequest(['repo' => 'https://codeberg.org/a/b'], 'SECRET');
            self::assertSame('https://codeberg.org/api/v1/repos/a/b/archive/main.zip', $gt['url']);
            self::assertSame('token SECRET', $gt['headers']['Authorization']);

            foreach ([$gh, $gl, $gt] as $req) {
                self::assertStringNotContainsString('SECRET', $req['url']);
            }
            self::assertSame(
                [],
                CosmeticPackSource::archiveRequest(['repo' => 'https://github.com/a/b'], '  ')['headers'],
            );

            $this->expectException(RuntimeException::class);
            CosmeticPackSource::archiveRequest(['repo' => 'https://github.com/a/b'], "x\r\nX-Evil: 1");
        }

        public function test_auth_header_is_dropped_on_cross_host_redirect(): void
        {
            // IP-literal public hosts so the SSRF guard needs no DNS.
            $zip = $this->zip(['r-main/effects/a.png' => self::PNG]);
            $history = [];
            $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
                new \GuzzleHttp\Psr7\Response(302, ['Location' => '/api/v1/moved.zip']),
                new \GuzzleHttp\Psr7\Response(302, ['Location' => 'https://1.1.1.1/archive.zip']),
                new \GuzzleHttp\Psr7\Response(200, [], (string) file_get_contents($zip)),
            ]));
            $stack->push(\GuzzleHttp\Middleware::history($history));

            $source = new CosmeticPackSource(new \GuzzleHttp\Client(['handler' => $stack]));
            $out = $source->sync(['repo' => 'https://8.8.8.8/o/r', 'path' => 'effects'], $this->dir . '/out', 'SECRET');

            self::assertSame(1, $out['copied']);
            self::assertCount(3, $history);
            self::assertSame('token SECRET', $history[0]['request']->getHeaderLine('Authorization'));
            self::assertSame(
                'token SECRET',
                $history[1]['request']->getHeaderLine('Authorization'),
                'same host keeps auth',
            );
            self::assertSame('1.1.1.1', $history[2]['request']->getUri()->getHost());
            self::assertFalse(
                $history[2]['request']->hasHeader('Authorization'),
                'cross-host hop must not carry the token',
            );
            foreach ($history as $h) {
                self::assertStringNotContainsString('SECRET', (string) $h['request']->getUri());
                // A source that stops sending must not hold the request forever.
                self::assertGreaterThan(0, $h['options']['timeout']);
                self::assertSame(120, $h['options']['curl'][\CURLOPT_LOW_SPEED_TIME] ?? null);
            }
        }

        public function test_redirect_to_private_address_is_refused(): void
        {
            $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
                new \GuzzleHttp\Psr7\Response(302, ['Location' => 'https://169.254.169.254/latest/meta-data']),
            ]));
            $source = new CosmeticPackSource(new \GuzzleHttp\Client(['handler' => $stack]));

            $this->expectException(RuntimeException::class);
            $source->sync(['repo' => 'https://8.8.8.8/o/r'], $this->dir . '/out', 'SECRET');
        }

        /** @return iterable<string, array{array}> */
        public static function badSources(): iterable
        {
            yield 'http' => [['repo' => 'http://github.com/a/b']];
            yield 'file' => [['repo' => 'file:///etc/passwd']];
            yield 'no repo path' => [['repo' => 'https://github.com']];
            yield 'one segment' => [['repo' => 'https://github.com/a']];
            yield 'credentials' => [['repo' => 'https://user:pw@github.com/a/b']];
            yield 'port' => [['repo' => 'https://github.com:8443/a/b']];
            yield 'query' => [['repo' => 'https://github.com/a/b?x=1']];
            yield 'branch traversal' => [['repo' => 'https://github.com/a/b', 'branch' => '../x']];
            yield 'path traversal' => [['repo' => 'https://github.com/a/b', 'path' => 'effects/../../']];
            yield 'path chars' => [['repo' => 'https://github.com/a/b', 'path' => 'a b;rm']];
        }

        public function test_a_pack_without_a_repository_downloads_nothing(): void
        {
            $history = [];
            $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([]));
            $stack->push(\GuzzleHttp\Middleware::history($history));

            $out = ( new CosmeticPackSource(new \GuzzleHttp\Client(['handler' => $stack])) )->sync(
                ['repo' => '', 'branch' => 'main', 'path' => ''],
                $this->dir . '/out',
                'SECRET',
            );

            self::assertSame(['copied' => 0, 'kept' => 0, 'failed' => []], $out);
            self::assertCount(0, $history);
            self::assertDirectoryDoesNotExist($this->dir . '/out');
        }

        #[DataProvider('badSources')]
        public function test_normalize_rejects_bad_sources(array $source): void
        {
            $this->expectException(RuntimeException::class);
            CosmeticPackSource::normalize($source);
        }

        public function test_public_guard_rejects_private_and_plain_http(): void
        {
            // PHPUnit's own failure is a RuntimeException too: a fail() inside this try would be caught.
            $accepted = $refusals = [];
            foreach ([
                'https://127.0.0.1/a/b',
                'https://10.0.0.5/a/b',
                'https://[::1]/a/b',
                'https://[::ffff:127.0.0.1]/a/b',
                'https://100.64.0.1/a/b',
                'http://8.8.8.8/a/b',
            ] as $url) {
                try {
                    CosmeticPackSource::assertPublicHttps($url);
                    $accepted[] = $url;
                } catch (RuntimeException $e) {
                    $refusals[] = $e->getMessage();
                }
            }
            self::assertSame([], $accepted);
            self::assertCount(6, $refusals);
            self::assertNull(CosmeticPackSource::assertPublicHttps('https://8.8.8.8/a/b'));
        }

        public function test_extract_takes_only_real_images_from_path_and_is_idempotent(): void
        {
            $zip = $this->zip([
                'cosmetics-main/effects/good.png' => self::PNG,
                'cosmetics-main/effects/../../evil.png' => self::PNG,
                'cosmetics-main/effects/fake.png' => '<?php echo 1;',
                'cosmetics-main/effects/frame.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>',
                'cosmetics-main/effects/svg-in-disguise.png' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>',
                'cosmetics-main/effects/Real Png.webp' => self::PNG,
                'cosmetics-main/effects/readme.md' => 'x',
                'cosmetics-main/effects/sub/nested.png' => self::PNG,
                'cosmetics-main/effects/sub/0.png' => self::PNG,
                'cosmetics-main/effects/sub/effect.json' => '{"name":"Sub","layers":[]}',
                'cosmetics-main/effects/bad/effect.json' => 'not json',
                'cosmetics-main/effects/a/b/deep.png' => self::PNG,
                'cosmetics-main/effects/effect.json' => '{}',
                'cosmetics-main/frames/other.png' => self::PNG,
            ]);
            $out = $this->dir . '/out';

            $first = ( new CosmeticPackSource() )->extract($zip, 'effects', $out);

            self::assertSame(4, $first['copied']);
            self::assertSame(
                ['fake.png (not an image)', 'svg-in-disguise.png (not an image)', 'bad/effect.json (bad manifest)'],
                $first['failed'],
            );
            // No SVG ever lands; the extension follows the detected type; one sub-folder level with its manifest.
            // scandir() collates by the process locale; sort() compares bytes on every machine.
            $landed = array_values(array_diff(scandir($out) ?: [], ['.', '..']));
            sort($landed);
            self::assertSame(['Real-Png.png', 'good.png', 'sub'], $landed);
            self::assertFileExists($out . '/sub/nested.png');
            self::assertFileExists($out . '/sub/0.png', 'a "0" stem must keep its name');
            self::assertFileExists($out . '/sub/effect.json');
            self::assertDirectoryDoesNotExist($out . '/a');
            self::assertFileDoesNotExist($this->dir . '/evil.png');

            $second = ( new CosmeticPackSource() )->extract($zip, 'effects', $out);
            self::assertSame(0, $second['copied']);
            self::assertSame(4, $second['kept']);
        }

        private function zip(array $entries): string
        {
            $path = $this->dir . '/pack.zip';
            $zip = new ZipArchive();
            $zip->open($path, ZipArchive::CREATE);
            foreach ($entries as $name => $bytes) {
                $zip->addFromString($name, $bytes);
            }
            $zip->close();

            return $path;
        }
    }
}
