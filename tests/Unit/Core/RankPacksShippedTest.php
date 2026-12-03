<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core;

use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use Flute\Core\Servers\RankPackManifest;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every rank pack the engine ships reads through the same manifest check an upload does. */
final class RankPacksShippedTest extends FluteTestCase
{
    private const DIR = __DIR__ . '/../../../public/assets/img/ranks';

    /** @return array<string, array{0: string}> */
    public static function packs(): array
    {
        $out = [];
        foreach (glob(self::DIR . '/*/pack.json') ?: [] as $file) {
            $out[basename(dirname($file))] = [dirname($file)];
        }

        return $out;
    }

    #[DataProvider('packs')]
    public function test_the_manifest_is_accepted_and_every_file_is_there(string $dir): void
    {
        $manifest = RankPackManifest::parse((string) file_get_contents($dir . '/pack.json'));

        self::assertNotNull($manifest, basename($dir) . ': manifest refused');
        if ($manifest['style'] === 'images') {
            foreach ($manifest['ranks'] as $rank) {
                $file = $dir . '/' . ( $rank['file'] ?? $rank['key'] . '.' . $manifest['format'] );
                self::assertFileExists($file);
            }
        }
    }

    public function test_the_own_svg_pack_is_clean_as_shipped(): void
    {
        foreach (glob(self::DIR . '/chevrons/*.svg') ?: [] as $file) {
            $svg = (string) file_get_contents($file);
            self::assertStringNotContainsString('<script', $svg);
            self::assertNotSame('', SvgSanitizer::clean($svg), basename($file));
        }
        self::assertCount(18, glob(self::DIR . '/chevrons/*.svg') ?: []);
    }
}
