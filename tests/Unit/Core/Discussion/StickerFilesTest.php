<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Discussion;

use Flute\Core\Discussion\Exceptions\StickerRejected;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerFiles;
use Flute\Core\Support\Media\AnimatedImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StickerFilesTest extends TestCase
{
    public function test_an_animated_gif_keeps_its_frames_and_loses_comments_and_trailing_bytes(): void
    {
        $frame = "\x21\xF9\x04\x00\x0A\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00";
        $loop = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
        $gif =
            "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF"
            . $loop
            . "\x21\xFE\x05hello\x00"
            . $frame
            . $frame
            . "\x3B"
            . '<?php echo 1;';

        $clean = AnimatedImages::cleanGif($gif);

        self::assertNotNull($clean);
        self::assertSame(2, $clean['frames']);
        self::assertStringNotContainsString('hello', $clean['bytes']);
        self::assertStringNotContainsString('<?php', $clean['bytes']);
        self::assertStringContainsString('NETSCAPE2.0', $clean['bytes']);
        self::assertStringEndsWith("\x3B", $clean['bytes']);
        if (function_exists('imagecreatefromstring')) {
            self::assertNotFalse(@imagecreatefromstring($clean['bytes']));
        }
        self::assertNull(AnimatedImages::cleanGif(substr($gif, 0, 40)), 'a cut file');
        self::assertNull(AnimatedImages::cleanGif('GIF89a' . str_repeat("\x00", 20)));
    }

    public function test_the_first_frame_of_an_animated_webp_is_a_picture_of_its_own(): void
    {
        $bytes = (string) file_get_contents(dirname(__DIR__, 4) . '/public/assets/emoji/noto/anim/2705.webp');
        self::assertTrue(AnimatedImages::isAnimatedWebp($bytes));

        $still = AnimatedImages::firstWebpFrame($bytes);

        self::assertNotNull($still);
        self::assertFalse(AnimatedImages::isAnimatedWebp($still));
        if (function_exists('imagecreatefromstring') && ( imagetypes() & IMG_WEBP ) !== 0) {
            $image = @imagecreatefromstring($still);
            self::assertNotFalse($image);
            self::assertSame(64, imagesx($image));
        }
    }

    public function test_a_lottie_without_scripts_or_files_is_taken(): void
    {
        $json = StickerFiles::lottie((string) gzencode((string) json_encode(self::lottie())));

        self::assertSame(512, json_decode($json, true)['w']);
    }

    #[DataProvider('refusedLotties')]
    public function test_a_lottie_that_could_run_or_fetch_something_is_refused(string $gzipped, string $code): void
    {
        $this->expectException(StickerRejected::class);
        $this->expectExceptionMessage($code);

        StickerFiles::lottie($gzipped);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedLotties(): iterable
    {
        $expression = self::lottie();
        $expression['layers'][0]['ks']['o']['x'] = 'var a = fetch("/x")';
        yield 'an expression' => [(string) gzencode((string) json_encode($expression)), 'lottie'];

        $image = self::lottie();
        $image['assets'] = [['id' => 'i', 'w' => 1, 'h' => 1, 'u' => 'https://example.test/', 'p' => 'a.png']];
        yield 'an outside image' => [(string) gzencode((string) json_encode($image)), 'lottie'];

        $deep = [];
        for ($i = 0; $i < 80; $i++) {
            $deep = ['a' => $deep];
        }
        yield 'too deep' => [(string) gzencode((string) json_encode(self::lottie() + ['d' => $deep])), 'lottie'];
        yield 'not gzip' => [(string) json_encode(self::lottie()), 'lottie'];
        yield 'not a lottie' => [(string) gzencode('{"a":1}'), 'lottie'];
        yield 'too large' => [str_repeat('x', StickerFiles::MAX_LOTTIE_BYTES + 1), 'size'];
    }

    public function test_no_ids_find_no_stickers_without_a_query(): void
    {
        self::assertSame([], ( new StickerCatalog() )->many([]));
    }

    public function test_sticker_keys_and_tokens(): void
    {
        self::assertSame('sticker_12', StickerCatalog::keyOf(12));
        self::assertSame(12, StickerCatalog::idOfKey('sticker_12'));
        self::assertNull(StickerCatalog::idOfKey('sticker_0'));
        self::assertNull(StickerCatalog::idOfKey('sticker_12x'));
        self::assertSame(
            [3, 12],
            StickerCatalog::idsIn('hi [sticker:3] [sticker:12] [sticker:3] [sticker:0] [sticker:x]'),
        );
        self::assertSame('[sticker:7]', StickerCatalog::token(7));
    }

    /** @return array<string, mixed> */
    private static function lottie(): array
    {
        return [
            'v' => '5.5.2',
            'fr' => 60,
            'ip' => 0,
            'op' => 60,
            'w' => 512,
            'h' => 512,
            'tgs' => 1,
            'layers' => [['ty' => 4, 'ks' => ['o' => ['a' => 0, 'k' => 100], 'p' => ['a' => 0, 'k' => [256, 256]]]]],
        ];
    }
}
