<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\ProfileEffectLayers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfileEffectLayersTest extends TestCase
{
    public function test_parses_layers_sorted_by_z_with_pack_relative_src_and_clamped_numbers(): void
    {
        $layers = ProfileEffectLayers::parse([
            [
                'file' => 'ace/2.png',
                'loop' => true,
                'start' => 4000,
                'duration' => 3000,
                'loop_delay' => 5000,
                'z' => 102,
            ],
            [
                'file' => 'ace.png',
                'loop' => false,
                'start' => 0,
                'duration' => 3000,
                'z' => 100,
                'x' => -99_999,
                'w' => 450,
                'h' => 880,
            ],
        ], 'assets/img/effects/');

        self::assertNotNull($layers);
        self::assertSame(['assets/img/effects/ace.png', 'assets/img/effects/ace/2.png'], array_column($layers, 'src'));
        self::assertSame(-2_000, $layers[0]['x']);
        self::assertFalse($layers[0]['loop']);
        self::assertSame(5000, $layers[1]['loop_delay']);
        self::assertSame(450, $layers[1]['w']);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalid(): iterable
    {
        yield 'not a list' => [['file' => 'a.png']];
        yield 'empty' => [[]];
        yield 'traversal' => [[['file' => '../secret.png']]];
        yield 'absolute' => [[['file' => '/etc/passwd.png']]];
        yield 'url' => [[['file' => 'https://evil.test/a.png']]];
        yield 'two levels' => [[['file' => 'a/b/c.png']]];
        yield 'svg' => [[['file' => 'a.svg']]];
        yield 'php' => [[['file' => 'a.php']]];
        yield 'string number' => [[['file' => 'a.png', 'start' => '10; drop']]];
        yield 'too many' => [array_fill(0, 13, ['file' => 'a.png'])];
        yield 'scalar' => ['layers'];
    }

    #[DataProvider('invalid')]
    public function test_rejects_malformed_layer_lists(mixed $raw): void
    {
        self::assertNull(ProfileEffectLayers::parse($raw, 'assets/img/effects'));
    }
}
