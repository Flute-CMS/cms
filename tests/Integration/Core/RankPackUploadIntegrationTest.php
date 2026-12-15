<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Exception;
use Flute\Admin\Packages\Server\Services\AdminServersService;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\RankPack;
use Flute\Core\Support\IconPacks\IconPackException;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use ZipArchive;

/**
 * A rank set uploaded as an archive: what an SVG may carry, what pack.json gives the readers, and that a set without one still works by file names.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RankPackUploadIntegrationTest extends IntegrationTestCase
{
    private const HOSTILE = <<<'SVG'
        <?xml version="1.0"?>
        <!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" onload="alert(1)" viewBox="0 0 8 8">
          <script>alert(document.cookie)</script>
          <foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><iframe src="https://evil.test"></iframe></body></foreignObject>
          <a xlink:href="javascript:alert(1)"><circle cx="4" cy="4" r="3" onclick="alert(2)"/></a>
          <image href="https://evil.test/track.png"/>
          <path d="M0 0h8v8z" fill="#123456"/>
        </svg>
        SVG;

    private string $pack;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pack = 'unitpack' . bin2hex(random_bytes(4));
        $this->tmp = sys_get_temp_dir() . '/flute-ranks-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        foreach ([$this->tmp, BASE_PATH . 'public/assets/img/ranks/' . $this->pack] as $dir) {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }

        parent::tearDown();
    }

    public function test_svgs_are_sanitized_and_the_manifest_feeds_names_and_thresholds(): void
    {
        $this->bootApp();

        $report = $this->upload([
            $this->pack . '/1.svg' => self::HOSTILE,
            $this->pack . '/2.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>',
            $this->pack . '/3.svg' => 'GIF89a not an svg at all',
            $this->pack . '/4.svg' =>
                '<svg xmlns="http://www.w3.org/2000/svg"><!--' . base64_encode(random_bytes(800_000)) . '--></svg>',
            $this->pack . '/notes.txt' => 'ignored',
            $this->pack . '/pack.json' => (string) json_encode([
                'name' => ['ru' => 'Шевроны', 'en' => 'Chevrons'],
                'format' => 'svg',
                'ranks' => [
                    ['key' => '1', 'title' => ['ru' => 'Новобранец', 'en' => 'Recruit'], 'min_points' => 0],
                    ['key' => '2', 'title' => 'Private', 'min_points' => 150],
                ],
            ]),
        ]);

        self::assertSame(['pack' => $this->pack, 'done' => 2, 'skipped' => 2, 'manifest' => 'ok'], $report);

        $dir = BASE_PATH . 'public/assets/img/ranks/' . $this->pack;
        self::assertSame(['1.svg', '2.svg', 'pack.json'], array_values(array_diff(scandir($dir), ['.', '..'])));

        $stored = (string) file_get_contents($dir . '/1.svg');
        foreach ([
            'script',
            'onload',
            'onclick',
            'foreignObject',
            'iframe',
            'javascript:',
            'evil.test',
            'DOCTYPE',
            'ENTITY',
        ] as $bad) {
            self::assertStringNotContainsStringIgnoringCase($bad, $stored);
        }
        self::assertStringContainsString('#123456', $stored, 'the drawing itself survives');

        $pack = RankPack::find($this->pack);
        self::assertNotNull($pack);
        self::assertTrue($pack->hasManifest());
        self::assertSame('images', $pack->style());
        self::assertNull($pack->rankFor(-1));
        self::assertSame('1', $pack->rankFor(149));
        self::assertSame('2', $pack->rankFor(150));
        self::assertSame('Private', $pack->title(2));
        self::assertNull($pack->title('9'));
        self::assertStringEndsWith('/assets/img/ranks/' . $this->pack . '/1.svg', strtok($pack->url('1'), '?'));
        self::assertSame('', $pack->url('9'));
        self::assertSame(['1', '2'], array_column($pack->all(), 'key'));
        self::assertSame([0, 150], array_column($pack->all(), 'min_points'));

        $server = new Server();
        $server->ranks = $this->pack;
        $server->ranks_format = 'webp';
        $html = $server->getRank('2', null);
        self::assertStringContainsString(
            $this->pack . '/2.svg',
            $html,
            'the manifest names the file, not the server field',
        );
        self::assertStringContainsString('alt="Private"', $html);

        // A second upload replaces the description: a refused manifest leaves a files-only set.
        $report = $this->upload([
            '5.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'pack.json' => '{"name": "x", "format": "svg", "ranks": [{"key": "5", "file": "../../../index.php"}]}',
        ], $this->pack . '.zip');

        self::assertSame(['pack' => $this->pack, 'done' => 1, 'skipped' => 0, 'manifest' => 'invalid'], $report);
        self::assertFileDoesNotExist($dir . '/pack.json');

        $pack = RankPack::find($this->pack);
        self::assertNotNull($pack, 'the cached description was dropped by the upload');
        self::assertFalse($pack->hasManifest());
        self::assertSame(['1', '2', '5'], array_column($pack->all(), 'key'));
        self::assertNull($pack->title('5'));
        self::assertNull($pack->rankFor(1000));
        self::assertStringContainsString(
            $this->pack . '/5.svg',
            $server->getRank('5', null),
            'a set without a manifest still draws the file it has, not the server\'s format',
        );
    }

    public function test_a_numeric_set_is_drawn_without_a_single_file(): void
    {
        $this->bootApp();

        $report = $this->upload(['pack.json' => (string) json_encode([
            'name' => 'Numbers',
            'style' => 'numeric',
            'tiers' => [
                ['from' => 1, 'to' => 9, 'color' => '#8a93a6'],
                ['from' => 10, 'to' => 19, 'color' => '#4C7DFF'],
            ],
        ])], $this->pack . '.zip');

        self::assertSame(['pack' => $this->pack, 'done' => 0, 'skipped' => 0, 'manifest' => 'ok'], $report);

        $pack = RankPack::find($this->pack);
        self::assertSame('numeric', $pack?->style());
        self::assertSame('#4c7dff', $pack->tier(12));
        self::assertNull($pack->tier(40));
        self::assertNull($pack->tier('abc'));

        $server = new Server();
        $server->ranks = $this->pack;

        self::assertSame('<span class="rank-numeric" style="--rank-color: #4c7dff; color: #4c7dff">12</span>', $server->getRank(
            '12',
            null,
        ));
        self::assertSame('<span class="rank-numeric">40</span>', $server->getRank('40', null));
        self::assertSame('', $server->getRank('"><script>', null));
    }

    public function test_an_archive_that_climbs_out_or_has_no_ranks_is_refused_whole(): void
    {
        $this->bootApp();
        $dir = BASE_PATH . 'public/assets/img/ranks/' . $this->pack;
        $refused = [];

        foreach ([
            [
                '../x.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
                $this->pack . '/1.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            ],
            [
                $this->pack . '/shell.php' => '<?php echo 1;',
                $this->pack . '/1.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            ],
            [$this->pack . '/readme.txt' => 'nothing to show'],
            [$this->pack . '/1.svg' => '<html><script>alert(1)</script></html>'],
        ] as $files) {
            $caught = null;
            try {
                $this->upload($files);
            } catch (Throwable $e) {
                $caught = $e;
            }
            $refused[] = $caught === null
                ? null
                : [
                    $caught::class,
                    $caught->getMessage(),
                    $caught->getPrevious() instanceof IconPackException ? $caught->getPrevious()->reason : null,
                ];

            self::assertSame([], glob($dir . '/*.{svg,php,json}', GLOB_BRACE) ?: []);
            self::assertFileDoesNotExist(dirname(BASE_PATH . 'public/assets/img/ranks') . '/x.svg');
        }

        $noImages = __('admin-server.ranks_upload.no_images');
        self::assertNotSame('admin-server.ranks_upload.no_images', $noImages);
        self::assertSame(
            [
                [Exception::class, 'ZIP Slip detected.',                null],
                [Exception::class, 'ZIP contains dangerous file type.', null],
                [Exception::class, $noImages,                           IconPackException::NO_FILES],
                [Exception::class, $noImages,                           IconPackException::NO_FILES],
            ],
            $refused,
        );

        self::assertNull(RankPack::find('no-such-pack-' . $this->pack));
        self::assertNull(RankPack::find('../' . $this->pack));
    }

    /**
     * @param array<string, string> $files
     * @return array{pack: string, done: int, skipped: int, manifest: string}
     */
    private function upload(array $files, ?string $name = null): array
    {
        $path = $this->tmp . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);

        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return app(AdminServersService::class)->uploadRankPack(
            new UploadedFile($path, $name ?? 'archive.zip', 'application/zip', null, true),
        );
    }
}
